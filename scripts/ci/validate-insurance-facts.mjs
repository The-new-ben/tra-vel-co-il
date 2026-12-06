// Sourced insurance facts on /travel-insurance/, static contract (theme 1.44.3).
//
// Fails when:
// - theme/tra-vel-v2/assets/data/insurance-facts.json does not parse, or a fact
//   has no registered source, no real ISO check date, a typed price, or a
//   currency amount;
// - copy that carries no source of its own (headings, intros, titles, notes,
//   captions, column names) prints digits, or a words only fact (Max) does;
// - the four H2 headings drift from the wording Google suggests, or the
//   regulator service index loses a row, a column or the slide's order;
// - ranking or brokering words appear (הכי זול, מומלץ, הכי טוב, הכי משתלם,
//   עמלה שלנו, כדאי לקנות);
// - page-experience.php calls the renderer anywhere but once, inside the
//   insurance branch, after the insurance-quote-section;
// - the new files carry nofollow, FAQPage, Offer, structured data, target
//   attributes, or em and en dashes;
// - the scoped stylesheet, the functions.php require or the workflow wiring is
//   missing.
// The rendered side (sources and dates beside every digit, stale and missing
// data rendering nothing) is covered by validate-insurance-facts-runtime.php.
//
// Run with: node scripts/ci/validate-insurance-facts.mjs
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative, resolve } from 'node:path';

const repoRoot = resolve(import.meta.dirname, '..', '..');
const themeRoot = join(repoRoot, 'theme', 'tra-vel-v2');
const dataPath = join(themeRoot, 'assets', 'data', 'insurance-facts.json');
const phpPath = join(themeRoot, 'inc', 'insurance-facts.php');
const dataRaw = readFileSync(dataPath, 'utf8');
const phpSource = readFileSync(phpPath, 'utf8');
const experience = readFileSync(join(themeRoot, 'page-experience.php'), 'utf8');
const functionsSource = readFileSync(join(themeRoot, 'functions.php'), 'utf8');
const appCss = readFileSync(join(themeRoot, 'assets', 'css', 'app.css'), 'utf8');

const failures = [];
let checks = 0;
const check = (condition, message) => {
  checks += 1;
  if (!condition) failures.push(message);
};

const digit = /\d/u;
const amount = /[$₪€£]|\d\s*(?:ש"ח|ש״ח|שקל|דולר|יורו)|(?:ש"ח|ש״ח)\s*\d/u;
const dashes = /[–—]/u;
const httpsUrl = /^https:\/\/[a-z0-9.-]+\.[a-z]{2,}\/[^\s"'<>]*$/iu;
const bannedWords = ['הכי זול', 'מומלץ', 'הכי טוב', 'הכי משתלם', 'עמלה שלנו', 'כדאי לקנות'];
const isIsoDate = value => {
  if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/u.test(value)) return false;
  const date = new Date(`${value}T00:00:00Z`);
  return !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === value;
};
const filled = value => typeof value === 'string' && value.trim() !== '';
const copyProblems = (value, where) => {
  if (!filled(value)) return [`${where} must be text`];
  const problems = [];
  if (digit.test(value)) problems.push(`${where} carries no source and must print no digits: ${value}`);
  if (amount.test(value)) problems.push(`${where} names a price or currency amount: ${value}`);
  if (dashes.test(value)) problems.push(`${where} uses em or en dash punctuation`);
  return problems;
};

// ---------------------------------------------------------------------------
// 1. The data file parses and declares the house schema.
// ---------------------------------------------------------------------------
let data = {};
try {
  data = JSON.parse(dataRaw);
} catch (error) {
  failures.push(`insurance-facts.json is not valid JSON: ${error.message}`);
}
check(data.schema === 'tra-vel-insurance-facts', 'insurance-facts.json must declare schema tra-vel-insurance-facts.');
check(data.schemaVersion === 1, 'insurance-facts.json must declare schemaVersion 1.');
check(data.maxAgeDays === 90, 'Insurance facts must expire after exactly ninety days.');
check(!dashes.test(dataRaw), 'insurance-facts.json must not carry em or en dash punctuation.');

// ---------------------------------------------------------------------------
// 2. The source registry.
// ---------------------------------------------------------------------------
const sources = data.sources && typeof data.sources === 'object' ? data.sources : {};
check(Object.keys(sources).length >= 10, 'The source registry must list the researched sources.');
for (const [id, source] of Object.entries(sources)) {
  check(/^[a-z0-9-]+$/u.test(id), `Source id ${id} must be a lowercase slug.`);
  check(filled(source?.label), `Source ${id} needs a label.`);
  check(filled(source?.publisher), `Source ${id} needs its publisher.`);
  check(httpsUrl.test(String(source?.url || '')), `Source ${id} needs an absolute https url.`);
}

// ---------------------------------------------------------------------------
// 3. Sections, headings, blocks and facts.
// ---------------------------------------------------------------------------
const expectedHeadings = [
  'מה כולל ביטוח נסיעות בסיסי',
  'ביטוח נסיעות חינם בכרטיס אשראי ובקופת חולים',
  'השוואת ביטוח נסיעות: מדד השירות של רשות שוק ההון',
  'ביטוח ביטול נסיעה עקב מלחמה',
];
const sections = Array.isArray(data.sections) ? data.sections : [];
check(JSON.stringify(sections.map(section => section?.heading)) === JSON.stringify(expectedHeadings), `The four H2 headings must be exactly, in order: ${expectedHeadings.join(' | ')}`);

const knownKinds = new Set(['table', 'items', 'list', 'matrix', 'documents', 'note']);
const knownTags = new Set(['first-layer', 'statute', 'circular', 'extension']);
const factIds = new Set();
const facts = [];
for (const section of sections) {
  for (const problem of copyProblems(section?.heading, `Heading of ${section?.id}`)) failures.push(problem);
  if (section?.intro !== undefined) for (const problem of copyProblems(section.intro, `Intro of ${section?.id}`)) failures.push(problem);
  for (const block of Array.isArray(section?.blocks) ? section.blocks : []) {
    const where = `${section?.id}/${block?.id}`;
    check(knownKinds.has(block?.kind), `Block ${where} has an unknown kind ${block?.kind}.`);
    for (const field of ['title', 'intro', 'caption', 'text']) {
      if (block?.[field] !== undefined) for (const problem of copyProblems(block[field], `Block ${where} ${field}`)) failures.push(problem);
    }
    for (const column of Array.isArray(block?.columns) ? block.columns : []) {
      for (const problem of copyProblems(column, `Block ${where} column`)) failures.push(problem);
    }
    if (block?.kind === 'note') continue;
    const blockFacts = ['items', 'matrix'].includes(block?.kind) ? [block?.fact] : (Array.isArray(block?.facts) ? block.facts : []);
    check(blockFacts.length > 0 && blockFacts.every(Boolean), `Block ${where} must hold at least one fact.`);
    for (const fact of blockFacts.filter(Boolean)) facts.push({ fact, kind: block.kind, where });
  }
}

for (const { fact, kind, where } of facts) {
  const id = String(fact.id || 'unknown');
  check(/^[a-z0-9-]+$/u.test(id), `Fact ${where}/${id} needs a lowercase slug id.`);
  check(!factIds.has(id), `Fact id ${id} is used twice.`);
  factIds.add(id);
  check(filled(fact.source) && Object.hasOwn(sources, fact.source), `Fact ${id} must cite a registered source, got ${fact.source}.`);
  for (const also of Array.isArray(fact.also) ? fact.also : []) check(Object.hasOwn(sources, also), `Fact ${id} cites an unregistered extra source ${also}.`);
  check(isIsoDate(fact.checkedAt), `Fact ${id} needs an ISO checkedAt date.`);
  if (fact.printedDate !== undefined) check(isIsoDate(fact.printedDate) && fact.printedDate <= fact.checkedAt, `Fact ${id} printedDate must be an ISO date on or before checkedAt.`);
  if (fact.locator !== undefined) check(filled(fact.locator), `Fact ${id} locator must be text.`);
  if (fact.tag !== undefined) check(knownTags.has(fact.tag), `Fact ${id} has an unknown tag ${fact.tag}.`);
  for (const field of ['amount', 'amounts', 'price', 'prices', 'currency', 'rate', 'rating', 'rank']) {
    check(!Object.hasOwn(fact, field), `Fact ${id} must never carry a typed price or rank (${field}).`);
  }
  const texts = [fact.label, fact.text, fact.note, fact.caption, ...(fact.items || []), ...((fact.documents || []).map(document => document?.label)), ...((fact.rows || []).map(row => row?.label))].filter(value => value !== undefined);
  for (const text of texts) {
    check(typeof text === 'string', `Fact ${id} holds a non text value where text is printed.`);
    check(!amount.test(String(text)), `Fact ${id} names a price or currency amount: ${text}`);
  }
  if (fact.wordsOnly) {
    for (const text of texts) check(!digit.test(String(text)), `Fact ${id} is words only and must print no digits: ${text}`);
  }
  for (const document of fact.documents || []) {
    check(filled(document?.label) && httpsUrl.test(String(document?.url || '')), `Fact ${id} has a policy document without a label or an https url.`);
  }
  if (kind === 'table' || kind === 'list') check(filled(fact.label) && filled(fact.text), `Fact ${id} needs a label and a text.`);
  if (kind === 'items') check(Array.isArray(fact.items) && fact.items.length > 0 && fact.items.every(item => filled(item) && !digit.test(item)), `Fact ${id} needs named items with no digits.`);
  if (kind === 'documents') check(Array.isArray(fact.documents) && fact.documents.length > 0, `Fact ${id} needs at least one policy document.`);
}
check(facts.length >= 30, `The data must hold the researched facts, found only ${facts.length}.`);

// No price anywhere in the file, outside URLs.
const walk = (value, path) => {
  if (typeof value === 'string') {
    if (!/\.url$|\.dataUrl$/u.test(path)) check(!amount.test(value), `${path} names a price or currency amount: ${value}`);
    return;
  }
  if (Array.isArray(value)) value.forEach((item, index) => walk(item, `${path}[${index}]`));
  else if (value && typeof value === 'object') Object.entries(value).forEach(([key, item]) => walk(item, `${path}.${key}`));
};
walk(data, 'insurance-facts');

// ---------------------------------------------------------------------------
// 4. The rows the brief pins down.
// ---------------------------------------------------------------------------
const byId = new Map(facts.map(({ fact }) => [fact.id, fact]));
const max = byId.get('max');
check(Boolean(max), 'The Max row must exist.');
check(max?.wordsOnly === true, 'The Max row must be marked words only.');
check(max && ![max.label, max.text, max.note].filter(Boolean).some(text => digit.test(text)), 'The Max row must contain no digits.');
for (const id of ['isracard', 'isracard-agency', 'leumi', 'cal', 'clalit-members', 'clalit-discharged', 'maccabi', 'leumit', 'meuhedet']) {
  check(byId.has(id), `Free days row ${id} must exist.`);
}
check(!/כולל ביטול|כולל כיסוי ביטול/u.test(String(byId.get('clalit-discharged')?.text || '')), 'The Clalit discharged soldiers row must not claim cancellation is included.');
const extensions = byId.get('permitted-extensions');
check(Array.isArray(extensions?.items) && extensions.items.length === 11, 'The eleven permitted extensions must be listed.');
check(extensions?.items?.includes('טלפון סלולארי') && !extensions?.items?.includes('טלפון'), 'The phone extension must read טלפון סלולארי.');
check(extensions?.tag === 'extension', 'The permitted extensions must be tagged as extensions.');
for (const id of ['medical-expenses', 'third-party', 'special-expenses', 'search-rescue']) {
  check(byId.get(id)?.tag === 'first-layer' && byId.get(id)?.source === 'circular-2016-1-26', `First layer row ${id} must be tagged first layer and cite the circular.`);
}
for (const id of ['prior-condition', 'cancel-from-sale', 'nuclear-family', 'reservists', 'extend-period', 'online-purchase']) {
  check(filled(byId.get(id)?.locator) && byId.get(id)?.source === 'circular-2016-1-26', `Consumer rule ${id} must cite the circular with a locator.`);
}
check(byId.get('circular-date')?.printedDate === '2017-01-01', 'The circular must carry its date, 1.1.2017.');
check(String(byId.get('circular-date')?.text || '').includes('שיימכרו או שיחודשו החל ביום 3 בספטמבר 2017'), 'The circular must say it applies to policies sold or renewed from 3.9.2017.');
const insurers = ['harel', 'migdal', 'phoenix', 'menora', 'aig', 'direct', 'passportcard', 'clal'];
for (const id of insurers) check(byId.has(id), `Insurer policy row ${id} must exist.`);
for (const id of ['cancelled-flight', 'airline-duty', 'special-circumstances', 'swords-of-iron', 'reservists-war']) {
  check(byId.has(id), `War cancellation fact ${id} must exist.`);
}
check(byId.get('swords-of-iron')?.source === 'aviation-law-amendment-2025' && (byId.get('swords-of-iron')?.also || []).includes('aviation-law-consolidated'), 'The 2025 amendment must cite the official Knesset text and the consolidated version it was read in.');
check(String(sources['aviation-law-2012']?.url || '').startsWith('https://fs.knesset.gov.il/'), 'The Aviation Services Law must link the official Knesset text.');
check(!/80%|מכל סיבה/u.test(dataRaw), 'No claim outside the research file (cancel for any reason, eighty percent) may be stored.');

// The regulator service index, as on page 18 of the slide deck.
const matrix = byId.get('service-index-2025');
const expectedColumns = ['חברה', 'משוקלל', 'תשלום תביעות: משוקלל', 'שיעור תשלום תביעות', 'מהירות טיפול בתביעות', 'טיפול בלקוחות', 'תלונות ציבור', 'זמן מענה טלפוני', 'כלים דיגיטליים'];
const expectedRows = [
  ['דיויד שילד', [95, 99, 98, 100, 91, 98, 83, 99]],
  ['ביטוח ישיר', [93, 95, 95, 95, 91, 95, 89, 88]],
  ['הפניקס', [92, 97, 97, 96, 88, 93, 81, 100]],
  ['AIG', [90, 99, 99, 100, 91, 84, 54, 99]],
  ['הראל', [89, 88, 95, 81, 89, 91, 79, 100]],
  ['כלל', [87, 87, 87, 88, 91, 83, 77, 99]],
  ['מנורה', [84, 88, 92, 83, 84, 83, 64, 94]],
  ['מגדל', [79, 80, 82, 79, 81, 83, 57, 96]],
  ['ממוצע', [89, 92, 93, 90, 88, 89, 73, 97]],
];
check(matrix?.caption === 'מדד השירות 2025, רשות שוק ההון, ביטוח וחיסכון, פורסם אוקטובר 2026, עמוד 18', 'The service index caption must read as briefed.');
check(matrix?.source === 'service-index-2025', 'The service index must cite the regulator deck.');
check(JSON.stringify(matrix?.columns) === JSON.stringify(expectedColumns), 'The service index columns must be named as on the slide.');
check(Array.isArray(matrix?.rows) && matrix.rows.length === 9, 'The service index must hold nine rows.');
check(JSON.stringify((matrix?.rows || []).map(row => [row.label, row.values])) === JSON.stringify(expectedRows), 'The service index rows must match the slide, in its order.');
check((matrix?.rows || []).filter(row => row.average).length === 1 && matrix?.rows?.at(-1)?.average === true, 'Only the last row may be the average.');

// ---------------------------------------------------------------------------
// 5. Words, markup and dashes in the new files.
// ---------------------------------------------------------------------------
for (const [name, source] of [['insurance-facts.json', dataRaw], ['inc/insurance-facts.php', phpSource]]) {
  for (const word of bannedWords) check(!source.includes(word), `${name} must not say ${word}.`);
  check(!/nofollow/iu.test(source), `${name} must not carry nofollow.`);
  for (const forbidden of ['FAQPage', 'Offer', 'Product', 'itemprop', 'itemscope', 'ld+json', 'schema.org', 'target=', 'sponsored', '<form']) {
    check(!source.includes(forbidden), `${name} must not carry ${forbidden}.`);
  }
  check(!dashes.test(source), `${name} must not carry em or en dash punctuation.`);
}
check(phpSource.includes("'ביטוח נסיעות לאירופה: מה לבדוק לפני רכישה'") && phpSource.includes("'/travel-insurance-europe/'"), 'The block must link the Europe guide with its own title.');
check(phpSource.includes('data-insurance-facts-boundary') && phpSource.includes('לא מוכרים ביטוח') && phpSource.includes('לא מקבלים עמלה'), 'The block must close with its boundary line.');

// ---------------------------------------------------------------------------
// 6. Wiring: one call, in the insurance branch only.
// ---------------------------------------------------------------------------
const callPattern = /tra_vel_v2_insurance_facts_render\(\s*\)/gu;
const calls = [...experience.matchAll(callPattern)];
check(calls.length === 1, `page-experience.php must call tra_vel_v2_insurance_facts_render() exactly once, found ${calls.length}.`);
if (calls.length === 1) {
  const at = calls[0].index;
  const branch = experience.lastIndexOf('<?php elseif ( $is_insurance ) : ?>', at);
  const quoteSection = experience.indexOf('<section class="section insurance-quote-section"', branch);
  const quoteSectionEnd = experience.indexOf('</section>', quoteSection);
  const branchEnd = experience.indexOf('<?php endif; ?>', quoteSectionEnd);
  const between = experience.slice(branch, at);
  check(branch >= 0 && quoteSection > branch && quoteSectionEnd < at && at < branchEnd, 'The renderer must be called inside the insurance branch, after the insurance-quote-section closes and before the branch ends.');
  check(!/<\?php\s+(?:else|elseif|endif)\b/u.test(between.slice('<?php elseif ( $is_insurance ) : ?>'.length)), 'No other branch may open between the insurance branch and the renderer call.');
}
const themePhp = [];
const collect = dir => {
  for (const name of readdirSync(dir)) {
    const path = join(dir, name);
    if (statSync(path).isDirectory()) collect(path);
    else if (name.endsWith('.php')) themePhp.push(path);
  }
};
collect(themeRoot);
for (const path of themePhp) {
  if (path === phpPath || path.endsWith('page-experience.php')) continue;
  check(!readFileSync(path, 'utf8').includes('tra_vel_v2_insurance_facts_render'), `${relative(repoRoot, path)} must not call the insurance facts renderer.`);
}
check(functionsSource.includes("require_once TRA_VEL_V2_PATH . '/inc/insurance-facts.php';"), 'functions.php must load inc/insurance-facts.php.');

// ---------------------------------------------------------------------------
// 7. The scoped stylesheet.
// ---------------------------------------------------------------------------
const cssStart = appCss.indexOf('/* Sourced insurance facts on /travel-insurance/');
const css = cssStart >= 0 ? appCss.slice(cssStart) : '';
check(cssStart >= 0, 'app.css must carry the scoped insurance facts block.');
check(!css.includes('@import'), 'The insurance facts styles must not import a new font.');
for (const marker of ['.insurance-facts {', '.insurance-facts-scroll {', 'overflow-x: auto', 'font-variant-numeric: tabular-nums', 'unicode-bidi: isolate', '#14202B', '#F1F5F4', '#DCE6E4', '#1C5DA4', '#3F6E33', '#A3195B', '#9FB3B0', 'border: 2px solid #14202B']) {
  check(css.includes(marker), `The insurance facts styles must include ${marker}.`);
}
const cssRules = css.replace(/\/\*[\s\S]*?\*\//gu, '');
const selectors = cssRules.match(/(^|[{}])\s*([^{}@]+)\{/gu) || [];
check(selectors.length > 20, 'The insurance facts style rules must be found.');
for (const selector of selectors) {
  const names = selector.replace(/^[{}]?\s*/u, '').replace(/\{$/u, '').split(',').map(part => part.trim()).filter(Boolean);
  for (const name of names) check(name.startsWith('.insurance-facts'), `Insurance facts style rule escapes its scope: ${name}`);
}
check(!/box-shadow|border-radius|linear-gradient\((?![^)]*#DCE6E4)/iu.test(cssRules), 'The insurance facts styles must not use soft shadows, rounded cards or decorative gradients.');

// ---------------------------------------------------------------------------
// 8. Both workflows run both validators.
// ---------------------------------------------------------------------------
for (const workflow of ['theme-ci.yml', 'deploy-theme.yml']) {
  const source = readFileSync(join(repoRoot, '.github', 'workflows', workflow), 'utf8');
  check(source.includes('node scripts/ci/validate-insurance-facts.mjs'), `${workflow} must run validate-insurance-facts.mjs.`);
  check(source.includes('php scripts/ci/validate-insurance-facts-runtime.php'), `${workflow} must run validate-insurance-facts-runtime.php.`);
}

if (failures.length) {
  console.error('Tra-Vel insurance facts validation failed:');
  failures.forEach(failure => console.error(`- ${failure}`));
  process.exit(1);
}
console.log(`Tra-Vel insurance facts validation passed (${checks} checks, ${facts.length} facts, ${Object.keys(sources).length} sources).`);
