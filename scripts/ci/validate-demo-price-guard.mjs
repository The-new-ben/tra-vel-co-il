// Demo price guard, client side (theme 1.44.1).
//
// Fails when a page shows a price, rating, review count or sample lodging
// that comes from a demo source:
// - the page templates may not read the demo discovery deal or hotel fields;
// - the bundled fallback destinations in app.js may not carry an amount;
// - the result card (setActiveDestination) shows the selected pin's real
//   found fare or asks for dates, never the demo headline, total or rating;
// - the dive-store cards and the travel-kit bundle carry no amount and no
//   sample lodging while the discovery data is demo;
// - /hotels/ (searchHotels, renderHotelAreaMap, renderHotelProperties) shows
//   no amount, guest score, review count or sample property while the hotel
//   payload is demo, and keeps the area guide and the assisted hotel check.
// The rendered PHP side (pins, server-rendered result card, dive shell) is
// covered by validate-demo-price-runtime.php.
//
// Not covered yet (known remaining demo amounts, tracked separately): the
// homepage route board and deal cards, the map route sheet, and the flight
// and package demo cards.
//
// Run with: node scripts/ci/validate-demo-price-guard.mjs
import { readdirSync, readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import vm from 'node:vm';

const repoRoot = resolve(import.meta.dirname, '..', '..');
const themeRoot = join(repoRoot, 'theme', 'tra-vel-v2');
const appPath = join(themeRoot, 'assets', 'js', 'app.js');
const appSource = readFileSync(appPath, 'utf8');
const globeSource = readFileSync(join(themeRoot, 'assets', 'js', 'globe-3d.js'), 'utf8');
const discovery = JSON.parse(readFileSync(join(themeRoot, 'assets', 'data', 'discovery-demo.json'), 'utf8'));
const hotelDemo = JSON.parse(readFileSync(join(themeRoot, 'assets', 'data', 'hotel-search-demo.json'), 'utf8'));

const failures = [];
let checks = 0;
const check = (condition, message) => {
  checks += 1;
  if (!condition) failures.push(message);
};
const amountPattern = /[$€£₪]\s?\d|\d\s?[$€£₪]|החל מ-/u;

// ---------------------------------------------------------------------------
// 1. Templates never read the demo discovery price, rating or lodging fields.
// ---------------------------------------------------------------------------
const templateFiles = [
  ...readdirSync(themeRoot).filter(name => name.endsWith('.php') && name !== 'functions.php'),
  ...readdirSync(join(themeRoot, 'template-parts')).filter(name => name.endsWith('.php')).map(name => `template-parts/${name}`)
];
const demoFieldRead = /\[\s*'(?:deal|hotel)'\s*\]|headline_price|total_per_person|per_person_total|room_total|headline_formatted|nightly_formatted/;
for (const file of templateFiles) {
  const source = readFileSync(join(themeRoot, file), 'utf8');
  const match = source.match(demoFieldRead);
  check(!match, `${file} reads the demo discovery field "${match?.[0]}"; a page may print only a real found fare.`);
  check(!source.includes('data-dive-footnote') && !source.includes('להמחשה'), `${file} still renders the illustration footnote.`);
}

// ---------------------------------------------------------------------------
// 2. The bundled fallback destinations carry no amount.
// ---------------------------------------------------------------------------
const fallbackBlock = appSource.slice(appSource.indexOf('const fallbackDestinations = {'), appSource.indexOf('let destinationData = '));
check(fallbackBlock.length > 100, 'The fallback destinations block must be found in app.js.');
check(!amountPattern.test(fallbackBlock), 'The fallback destinations in app.js carry a planning amount; without a real fare they must stay empty.');
check(!appSource.includes('להמחשה') && !appSource.includes('diveStoreFootnoteText'), 'app.js still carries the illustration footnote.');

// ---------------------------------------------------------------------------
// 3. The arrival card names the pin's provider and found-on line.
// ---------------------------------------------------------------------------
check(/dataset\.foundProvider/.test(globeSource) && /dataset\.foundFreshness/.test(globeSource), 'The arrival card must read the pin\'s provider and found-on line.');

// ---------------------------------------------------------------------------
// Stub DOM and the real client.
// ---------------------------------------------------------------------------
class FakeClassList {
  constructor() { this.names = new Set(); }
  add(...names) { names.forEach(name => this.names.add(name)); }
  remove(...names) { names.forEach(name => this.names.delete(name)); }
  contains(name) { return this.names.has(name); }
  toggle(name, force) {
    const enabled = force === undefined ? !this.names.has(name) : Boolean(force);
    if (enabled) this.names.add(name); else this.names.delete(name);
    return enabled;
  }
}

class FakeElement {
  constructor(tagName = 'div') {
    this.tagName = String(tagName).toUpperCase();
    this.dataset = {};
    this.style = {};
    this.hidden = false;
    this.disabled = false;
    this.className = '';
    this.type = '';
    this.href = '';
    this.classList = new FakeClassList();
    this.attributes = new Map();
    this.queries = new Map();
    this.children = [];
    this.parentElement = null;
    this._textContent = '';
  }
  get textContent() { return this._textContent; }
  set textContent(value) { this._textContent = String(value); this.children = []; }
  closest() { return null; }
  matches() { return false; }
  querySelector(selector) { return this.queries.get(selector) || null; }
  querySelectorAll() { return []; }
  addEventListener() {}
  focus() {}
  setAttribute(name, value) { this.attributes.set(name, String(value)); }
  getAttribute(name) { return this.attributes.get(name) ?? null; }
  removeAttribute(name) { this.attributes.delete(name); }
  replaceChildren(...children) { this.children = children; this._textContent = ''; children.forEach(child => { if (child && typeof child === 'object') child.parentElement = this; }); }
  append(...children) { this.children.push(...children); children.forEach(child => { if (child && typeof child === 'object') child.parentElement = this; }); }
}

function collectNodes(node, out = []) {
  if (!node || typeof node === 'string') return out;
  out.push(node);
  (node.children || []).forEach(child => collectNodes(child, out));
  return out;
}

// Everything a visitor or a screen reader receives from a subtree.
function renderedText(node) {
  return collectNodes(node).flatMap(item => [item._textContent || '', ...[...item.attributes.entries()].filter(([name]) => ['aria-label', 'alt', 'title'].includes(name)).map(([, value]) => value)]).join(' | ');
}

const documentQueries = new Map();
const documentStub = {
  readyState: 'complete',
  visibilityState: 'visible',
  documentElement: { dataset: {} },
  body: new FakeElement('body'),
  addEventListener() {},
  dispatchEvent() { return true; },
  querySelector(selector) { return documentQueries.get(selector) || null; },
  querySelectorAll(selector) { return documentQueries.has(selector) ? [documentQueries.get(selector)] : []; },
  createElement(tagName) { return new FakeElement(tagName); },
  createTextNode(value) { return String(value); }
};
const windowStub = {
  traVelV2: { hotelSearchUrl: 'https://tra-vel.co.il/wp-json/tra-vel/v2/hotels/search', assetUrl: 'https://tra-vel.co.il/assets/', homeUrl: 'https://tra-vel.co.il/' },
  traVelGlobe3D: { zoom() {}, focusPoint() {}, focusDestination() {}, focusHub() {}, setDestinations() {}, setExplorationHubs() {}, clearSelection() {}, pulseRoute() {} },
  location: { origin: 'https://tra-vel.co.il', pathname: '/', search: '', hash: '', assign() {} },
  history: { pushState() {}, replaceState() {} },
  crypto: { randomUUID: () => '11111111-2222-4333-8444-555555555555' },
  matchMedia: () => ({ matches: false }),
  localStorage: { getItem: () => null, setItem() {}, removeItem() {}, clear() {} },
  sessionStorage: { getItem: () => null, setItem() {}, removeItem() {}, clear() {} },
  addEventListener() {},
  setTimeout: () => 1,
  clearTimeout() {}
};
class FakeFormData {
  constructor(form) { this.pairs = form?.pairs || []; }
  [Symbol.iterator]() { return this.pairs[Symbol.iterator](); }
}
let nextHotelPayload = null;
const context = vm.createContext({
  AbortController,
  CSS: { escape: value => String(value) },
  FormData: FakeFormData,
  URL,
  URLSearchParams,
  console,
  CustomEvent: class CustomEvent { constructor(type, options = {}) { this.type = type; this.detail = options.detail; } },
  document: documentStub,
  navigator: {},
  window: windowStub,
  fetch: async () => ({ ok: true, status: 200, json: async () => JSON.parse(JSON.stringify(nextHotelPayload)) }),
  setTimeout: windowStub.setTimeout,
  clearTimeout: windowStub.clearTimeout
});
new vm.Script(appSource, { filename: appPath }).runInContext(context);
const run = expression => vm.runInContext(expression, context);
const runJson = expression => JSON.parse(run(`JSON.stringify(${expression})`));

// The result card side effects outside the card are not under test here.
run(`
  setActivePlanningSelection = () => {};
  syncMapDestinationLinks = () => {};
  renderHomeRouteComparison = () => {};
  updateHomeDestinationPlan = () => {};
  updateDestinationPlan = () => {};
  updateGlobeSelectionRail = () => {};
  syncDiscoveryTripContext = () => {};
`);

// ---------------------------------------------------------------------------
// The demo discovery source as the REST endpoint formats it.
// ---------------------------------------------------------------------------
const money = (amount, currency = 'USD') => `${{ USD: '$', EUR: '€', GBP: '£', ILS: '₪' }[currency] || `${currency} `}${Math.round(Number(amount)).toLocaleString('en-US')}`;
const demoItems = discovery.destinations.map(item => {
  const currency = item.deal.currency || 'USD';
  return {
    ...item,
    url: `https://tra-vel.co.il/destinations/${item.id}/`,
    deal: { ...item.deal, headline_formatted: money(item.deal.headline_price, currency), total_formatted: money(item.deal.total_per_person, currency) },
    hotel: { ...item.hotel, nightly_formatted: money(item.hotel.nightly, item.hotel.currency || currency), per_person_formatted: money(item.hotel.per_person_total, item.hotel.currency || currency) }
  };
});
const demoMarks = [...new Set(demoItems.flatMap(item => [
  item.deal.headline_formatted, item.deal.total_formatted, item.hotel.nightly_formatted, `${item.hotel.rating}★`, item.hotel.name
]))];
run(`discoveryDataMode = 'demo'; discoveryFreshness = 'fallback'; discoveryCacheState = 'degraded_fallback';`);
run(`destinationData = Object.fromEntries(${JSON.stringify(demoItems)}.map(item => [item.id, normalizeDestination(item)]));`);
check(runJson(`Object.keys(destinationData).length`) === demoItems.length, 'The demo discovery destinations must load through the production normalizer.');
check(runJson(`destinationData.budapest.price`) === money(demoItems.find(item => item.id === 'budapest').deal.headline_price), 'The harness must hold the demo headline price, so the guard proves it is never shown.');

// ---------------------------------------------------------------------------
// 4. Result card: the real found fare or "choose dates", never a demo price.
// ---------------------------------------------------------------------------
const resultSelectors = ['[data-result-context]', '[data-result-city]', '[data-result-state-label]', '[data-result-price]', '[data-result-total]', '[data-result-note]', '[data-result-airport]', '[data-result-hotel]', '[data-result-weather]', '[data-result-tags]'];
const resultCard = new FakeElement('article');
resultSelectors.forEach(selector => resultCard.queries.set(selector, new FakeElement('span')));
documentQueries.set('[data-map-result]', resultCard);
const resultText = () => resultSelectors.map(selector => renderedText(resultCard.queries.get(selector))).join(' | ');
const scopeNote = 'מחיר שנמצא בחיפושים אחרונים, לא כולל שינויים וכבודה. המחיר הסופי נסגר אצל ספק ההזמנה.';
const foundPin = new FakeElement('button');
foundPin.dataset = { destination: 'budapest', foundPrice: '₪359', foundHeadline: 'מ-₪359 הלוך ושוב, טיסה ישירה', foundProvider: 'Aviasales' };
foundPin.closest = selector => (selector === '[data-globe-3d]' ? { dataset: { bookScopeNote: scopeNote } } : null);
documentQueries.set('.price-pin[data-destination="budapest"][data-found-price]', foundPin);

for (const layer of ['deals', 'hotels']) {
  run(`activeLayer = ${JSON.stringify(layer)};`);
  for (const item of demoItems) {
    try {
      run(`setActiveDestination(${JSON.stringify(item.id)}, null, { animate: false, responseState: 'fallback', globeFocus: false })`);
    } catch (error) {
      check(false, `setActiveDestination(${item.id}) failed in the demo harness: ${error.message}`);
      continue;
    }
    const text = resultText();
    for (const mark of demoMarks) {
      check(!text.includes(mark), `The ${layer} result card for ${item.id} shows "${mark}" from the demo discovery source.`);
    }
    check(!/[$€£]\s?\d|החל מ-/u.test(text), `The ${layer} result card for ${item.id} shows a planning amount: ${text}`);
    if (layer === 'deals') {
      const price = resultCard.queries.get('[data-result-price]').textContent;
      if (item.id === 'budapest') {
        check(price === foundPin.dataset.foundHeadline, `The result card must show the selected pin's real fare, got "${price}".`);
        check(resultCard.queries.get('[data-result-note]').textContent === scopeNote, 'A real fare in the result card must carry the found-price scope note.');
      } else {
        check(price === 'בחרו תאריכים', `Without a real fare the result card for ${item.id} must ask for dates, got "${price}".`);
      }
    }
  }
}
run(`activeLayer = 'deals';`);

// ---------------------------------------------------------------------------
// 5. Dive store: no amount and no sample lodging while the data is demo.
// ---------------------------------------------------------------------------
for (const item of demoItems) {
  const demoRoutes = discovery.route_sets?.[item.id] || [{ currency: 'USD', costs: { insurance: 72 } }];
  let cards = [];
  let bundle = null;
  try {
    cards = runJson(`diveDestinationCards(destinationData[${JSON.stringify(item.id)}])`);
    bundle = runJson(`diveBundleCard(destinationData[${JSON.stringify(item.id)}], ${JSON.stringify(demoRoutes)})`);
  } catch (error) {
    check(false, `The dive store for ${item.id} failed in the demo harness: ${error.message}`);
    continue;
  }
  check(cards.length > 0, `The dive store for ${item.id} must render its service cards.`);
  check(cards.every(card => card.price === null || card.price === undefined), `A dive card for ${item.id} carries a demo amount.`);
  check(!bundle || bundle.price === null || bundle.price === undefined, `The travel-kit bundle for ${item.id} carries a demo route amount.`);
  const cardText = JSON.stringify(cards);
  check(!cardText.includes(item.hotel.area) && !cardText.includes(item.hotel.name) && !cardText.includes('★'), `The dive lodging card for ${item.id} shows the sample lodging or its rating.`);
}

// ---------------------------------------------------------------------------
// 6. /hotels/: no demo amount, guest score, review count or sample property.
// ---------------------------------------------------------------------------
function hotelPayload(mode, query = {}) {
  const search = { destination: 'BUD', checkin: '2027-01-20', checkout: '2027-01-24', adults: 2, children: 0, rooms: 1, min_price: 0, max_price: 2000, stars: 0, area: '', free_cancellation: false, breakfast: false, family: false, sort: 'smart', limit: 12, currency: 'EUR', nights: 4, ...query };
  const matching = hotelDemo.properties.filter(property => !search.area || property.area_id === search.area).sort((a, b) => b.score - a.score);
  const areas = hotelDemo.areas.map(area => ({ ...area, visible_properties: matching.filter(property => property.area_id === area.id).length }));
  const areaIndex = Object.fromEntries(areas.map(area => [area.id, area]));
  const travelers = Math.max(1, search.adults + search.children);
  const properties = matching.map(property => {
    const pricing = { ...property.pricing };
    for (const key of ['nightly', 'base', 'taxes', 'fees', 'total_stay']) pricing[`${key}_formatted`] = money(pricing[key], 'EUR');
    pricing.per_person = Math.ceil(pricing.total_stay / travelers);
    pricing.per_person_formatted = money(pricing.per_person, 'EUR');
    return { ...property, area: areaIndex[property.area_id] || null, pricing, stay_nights: search.nights };
  });
  return {
    meta: { contract_version: hotelDemo.contract_version, data_mode: mode, generated_at: '2026-12-06T12:00:00Z', cache_state: 'miss', cache_ttl: 900, result_count: properties.length, disclaimer: '' },
    search, provider_status: hotelDemo.provider_status, adapter_status: [], destination: hotelDemo.destination, areas, properties, recommended: properties[0]?.id ?? null
  };
}
const hotelRegions = {
  status: new FakeElement('p'),
  pins: new FakeElement('div'),
  results: new FakeElement('div'),
  areaName: new FakeElement('h3'),
  areaProfile: new FakeElement('p'),
  areaTags: new FakeElement('div'),
  areaTradeoff: new FakeElement('span')
};
documentQueries.set('[data-hotel-status]', hotelRegions.status);
documentQueries.set('[data-hotel-map-pins]', hotelRegions.pins);
documentQueries.set('[data-hotel-results]', hotelRegions.results);
documentQueries.set('[data-hotel-area-name]', hotelRegions.areaName);
documentQueries.set('[data-hotel-area-profile]', hotelRegions.areaProfile);
documentQueries.set('[data-hotel-area-tags]', hotelRegions.areaTags);
documentQueries.set('[data-hotel-area-tradeoff]', hotelRegions.areaTradeoff);
const hotelPageText = () => Object.values(hotelRegions).map(renderedText).join(' | ');
function hotelForm(area = '') {
  const form = new FakeElement('form');
  form.dataset = {};
  form.elements = { area: { value: area } };
  form.pairs = [['destination', 'BUD'], ['checkin', '2027-01-20'], ['checkout', '2027-01-24'], ['adults', '2'], ['area', area]];
  form.queries.set('[type="submit"]', new FakeElement('button'));
  return form;
}
async function searchHotelPage(mode, area = '') {
  nextHotelPayload = hotelPayload(mode, { area });
  context.__hotelForm = hotelForm(area);
  await run('searchHotels(__hotelForm)');
  return hotelPageText();
}

const hotelDemoMarks = [
  ...hotelDemo.areas.map(area => money(area.average_nightly, 'EUR')),
  ...hotelDemo.properties.flatMap(property => [
    money(property.pricing.nightly, 'EUR'), money(property.pricing.total_stay, 'EUR'),
    `${property.guest_score}/10`, property.review_count.toLocaleString('he-IL'), property.review_count.toLocaleString('en-US'),
    property.name, property.room.name
  ]),
  'חוות דעת', 'דוגמת', 'ציון התאמה'
];

// Control: a live payload does print its amounts and scores, so the harness
// really reads what the cards render.
const liveText = await searchHotelPage('live');
check(/€\s?\d/.test(liveText) && liveText.includes('חוות דעת'), 'Harness control: a live hotel payload must render amounts and reviews, otherwise the demo checks below prove nothing.');

for (const area of ['', ...hotelDemo.areas.map(item => item.id)]) {
  const label = area || 'all areas';
  let text = '';
  try {
    text = await searchHotelPage('demo', area);
  } catch (error) {
    check(false, `The /hotels/ demo search (${label}) failed in the harness: ${error.message}`);
    continue;
  }
  for (const mark of hotelDemoMarks) {
    check(!text.includes(mark), `/hotels/ (${label}) shows "${mark}" from the demo hotel source.`);
  }
  check(!/[$€£₪]\s?\d|\d\s?[$€£₪]|\d(?:\.\d)?\/10/u.test(text), `/hotels/ (${label}) shows a demo amount or score: ${text}`);
  check(hotelRegions.pins.children.length === hotelDemo.areas.length, `/hotels/ (${label}) must keep one map pin per area.`);
  check(hotelDemo.areas.every(item => text.includes(item.short_name)), `/hotels/ (${label}) map pins must keep naming every area.`);
  const chosen = hotelDemo.areas.find(item => item.id === area) || hotelDemo.areas.find(item => item.id === hotelDemo.properties.slice().sort((a, b) => b.score - a.score)[0].area_id);
  check(hotelRegions.areaName.textContent === chosen.name && hotelRegions.areaProfile.textContent.includes(chosen.profile), `/hotels/ (${label}) must keep the area guide in words.`);
  const planning = collectNodes(hotelRegions.results).find(node => 'hotelPlanningState' in node.dataset);
  check(Boolean(planning), `/hotels/ (${label}) must show the honest no-real-prices state instead of sample hotels.`);
  check(!collectNodes(hotelRegions.results).some(node => /hotel-offer\b/.test(node.className) && !/hotel-offer-action/.test(node.className)), `/hotels/ (${label}) still renders a sample hotel card.`);
  const action = collectNodes(hotelRegions.results).find(node => node.className.includes('hotel-offer-action'));
  check(action?.textContent === 'בקשו בדיקת מלון', `/hotels/ (${label}) must keep the assisted hotel check, got "${action?.textContent}".`);
}

if (failures.length) {
  console.error('Tra-Vel demo price guard failed:');
  [...new Set(failures)].forEach(failure => console.error(`- ${failure}`));
  process.exit(1);
}
console.log(`Tra-Vel demo price guard passed (${checks} checks: templates, fallback data, arrival card, result card, dive store and /hotels/ show no demo amount, rating, review count or sample lodging).`);
