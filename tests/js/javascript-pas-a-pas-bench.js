#!/usr/bin/env node
/* JavaScript pas à pas — the bench of the levels under Node (design/validated/serious-games-javascript-pas-a-pas.md §6).

   The same checks as the administrator's « Banc des tickets » (benchcore.js), against the tickets of
   config/serious_games/javascript-pas-a-pas/tickets/*.yaml, plus one only Node can make: every program
   that runs without a page is replayed on Node itself, and must print exactly what the game's
   interpreter prints (jsi.js). Run it from the repository's root, after any change to the levels:

     node tests/js/javascript-pas-a-pas-bench.js            every level
     node tests/js/javascript-pas-a-pas-bench.js N17        one level, challenge or « lecture éclair »

   The YAML is read with js-yaml through npx (a development tool, nothing of it reaches the package). */
'use strict';
const vm = require('vm'), fs = require('fs'), path = require('path'), util = require('util');
const { execFileSync } = require('child_process');

const ROOT = path.resolve(__dirname, '../..');
const PKG = path.join(ROOT, 'public/serious-games/javascript-pas-a-pas');
const TICKETS = path.join(ROOT, 'config/serious_games/javascript-pas-a-pas/tickets');

function load() {
  const ctx = { console };
  ctx.window = ctx; ctx.globalThis = ctx; ctx.self = ctx;
  vm.createContext(ctx);
  const html = fs.readFileSync(path.join(PKG, 'bench.html'), 'utf8');
  const files = [...html.matchAll(/<script src="([^"]+)"><\/script>/g)].map(m => m[1]).filter(f => !/bench-page\.js$/.test(f));
  files.filter(f => fs.existsSync(path.join(PKG, f))).forEach(f => vm.runInContext(fs.readFileSync(path.join(PKG, f), 'utf8'), ctx, { filename: f }));
  return ctx;
}
/* What real JavaScript prints: strict mode, console.log as Node formats it, a second at most. */
function native(src) {
  const out = [];
  const sandbox = { console: { log: (...a) => out.push(util.format(...a)), info: (...a) => out.push(util.format(...a)), error: (...a) => out.push(util.format(...a)), warn: (...a) => out.push(util.format(...a)) } };
  try {
    vm.runInNewContext('"use strict";\n' + src, sandbox, { timeout: 1000 });
  } catch (e) {
    return out.map(l => l + '\n').join('') + 'ERR ' + (e && e.name) + ': ' + (e && e.message);
  }
  return out.map(l => l + '\n').join('');
}
function scenario() {
  const tickets = [];
  if (!fs.existsSync(TICKETS)) return { tickets };
  fs.readdirSync(TICKETS).filter(f => /\.ya?ml$/.test(f)).sort().forEach(f => {
    const json = execFileSync('npx', ['--yes', 'js-yaml@4.1.0', path.join(TICKETS, f)], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] });
    (JSON.parse(json).tickets || []).forEach(t => tickets.push(t));
  });
  return { tickets };
}

const G = load();
const only = process.argv[2] || '';
const res = G.JPPBench.run({ only, scenario: scenario(), native });
let failures = 0;
res.forEach(r => {
  if (r.ok) return;
  failures++;
  console.log('✗ ' + r.id + ' · ' + r.title);
  r.problems.forEach(p => console.log('    ' + p));
});
console.log(res.length + ' contrôles, ' + failures + ' en échec.');
process.exit(failures ? 1 : 0);
