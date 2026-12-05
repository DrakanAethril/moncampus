/* JavaScript pas à pas — the game's half of the levels (design/validated/serious-games-javascript-pas-a-pas.md §3).

   The server's half lives in config/serious_games/javascript-pas-a-pas/tickets/*.yaml: each level's steps
   in order, the questions it corrects itself (« Comprendre »: an explanation to choose, each wrong one a
   named misconception), and how many written hints it may give. This half holds what the browser
   measures: the lessons, the programs the student predicts, follows, completes, repairs and writes, the
   reference each one is checked against on the visible case and the hidden ones, the written hints, the
   pools of the mastery challenges (which the reminders draw from too) and the « lectures éclair ». A step
   is found by its level and its identifier, never by its rank.

   JPPContent.level(def) · mastery(def) · final(def) · flash(def)   register (the chapter files do)
   JPPContent.get(id) · all() · flashes() · chapters · notions · chipsFor(seen, first) · hintsOf(def)
*/
(function (root) {
  'use strict';
  var levels = [], byId = {}, flashes = [];

  var CHAPTERS = [
    { n: 1, title: 'Afficher et calculer', time: '1 h 15', compare: 'lines' },
    { n: 2, title: 'Décider', time: '3 h 30', compare: 'lines', core: true },
    { n: 3, title: 'Répéter', time: '3 h 30', compare: 'lines', core: true },
    { n: 4, title: 'Tableaux et objets', time: '3 h 30', compare: 'lines', core: true },
    { n: 5, title: 'Grilles et tableaux d’objets', time: '3 h 30', compare: 'lines', core: true },
    { n: 6, title: 'Les fonctions', time: '1 h 45', compare: 'lines' },
    { n: 7, title: 'Révision', time: '30 min', compare: 'lines' },
    { n: 8, title: 'JavaScript dans une page', time: '1 h', compare: 'html' }
  ];

  /* The notions of « Mon carnet », chapter by chapter. A notion is « vue » once one of its lessons was
     opened, « pratiquée » once a level that teaches it is done, « maîtrisée » once the mastery challenge
     covering it is won; ⚡ is added when a « lecture éclair » covering it reached 7 out of 8. `chips` are
     the words it adds to the bar of words; a word ending in « ( » is a function, and needs an entry of
     the notebook's « Fonctions et méthodes ». */
  var NOTIONS = [
    { id: 'log', ch: 1, label: 'console.log', g: '»', chips: ['console.log('] },
    { id: 'variables', ch: 1, label: 'let et const', g: '=', chips: ['let', 'const', '='] },
    { id: 'calculs', ch: 1, label: 'calculs', g: '+', chips: ['+', '-', '*', '/', '%', 'Math.floor(', 'Math.round(', '.toFixed('] },
    { id: 'concat', ch: 1, label: 'assembler du texte', g: '`', chips: ['`${}`', '+'] },
    { id: 'comparer', ch: 2, label: 'comparer', g: '<', chips: ['===', '!==', '<', '>', '<=', '>='] },
    { id: 'if', ch: 2, label: 'if', g: '?', chips: ['if', '()', '{}'] },
    { id: 'else', ch: 2, label: 'else', g: ':', chips: ['else'] },
    { id: 'elseif', ch: 2, label: 'else if', g: '⋮', chips: ['else if'] },
    { id: 'bornes', ch: 2, label: 'les bornes', g: '[', chips: [] },
    { id: 'etou', ch: 2, label: '&& ||', g: '&', chips: ['&&', '||'] },
    { id: 'non', ch: 2, label: '! et parenthèses', g: '!', chips: ['!'] },
    { id: 'imbrique', ch: 2, label: 'if imbriqués', g: '⊂', chips: [] },
    { id: 'identique', ch: 2, label: '=== et switch', g: '≡', chips: ['switch', 'case', 'break', 'default'] },
    { id: 'while', ch: 3, label: 'while', g: '↻', chips: ['while', '++', '--'] },
    { id: 'for', ch: 3, label: 'for', g: '#', chips: ['for'] },
    { id: 'pas', ch: 3, label: 'compter autrement', g: '↓', chips: ['+=', '-='] },
    { id: 'accumuler', ch: 3, label: 'accumuler', g: 'Σ', chips: ['+=', '*='] },
    { id: 'compter', ch: 3, label: 'compter', g: 'n', chips: [] },
    { id: 'extremum', ch: 3, label: 'le plus grand', g: '▲', chips: [] },
    { id: 'reste', ch: 3, label: '% continue break', g: '%', chips: ['continue', 'break'] },
    { id: 'chercher', ch: 3, label: 'chercher', g: '⌕', chips: ['true', 'false'] },
    { id: 'imbriquees', ch: 3, label: 'boucles imbriquées', g: '⊞', chips: [] },
    { id: 'tableau', ch: 4, label: 'un tableau', g: '[]', chips: ['[', ']', '.length'] },
    { id: 'parcourir', ch: 4, label: 'parcourir', g: '→', chips: ['of'] },
    { id: 'ajouter', ch: 4, label: 'ajouter, modifier', g: '+[', chips: ['.push(', '.pop('] },
    { id: 'totaliser', ch: 4, label: 'totaliser', g: 'Σ', chips: ['Math.max(', 'Math.min(', '...'] },
    { id: 'filtrer', ch: 4, label: 'filtrer', g: '⊃', chips: ['.join('] },
    { id: 'chercher-tab', ch: 4, label: 'chercher', g: '∈', chips: ['.includes(', '.indexOf('] },
    { id: 'objet', ch: 4, label: 'un objet', g: '{}', chips: ['{', '}', ':'] },
    { id: 'cle', ch: 4, label: 'parcourir un objet', g: '??', chips: ['in', 'Object.keys(', 'Object.entries(', '??', 'undefined'] },
    { id: 'occurrences', ch: 4, label: 'compter les occurrences', g: '#', chips: [] },
    { id: 'grille', ch: 5, label: 'une grille', g: '▦', chips: ['][' ] },
    { id: 'parcours2d', ch: 5, label: 'parcourir une grille', g: '⊞', chips: [] },
    { id: 'enregistrements', ch: 5, label: 'un tableau d’objets', g: '☰', chips: [] },
    { id: 'filtrer2d', ch: 5, label: 'filtrer, totaliser', g: '⊃', chips: [] },
    { id: 'meilleur', ch: 5, label: 'le meilleur', g: '★', chips: [] },
    { id: 'cletableau', ch: 5, label: 'un tableau dans un objet', g: '⊂', chips: [] },
    { id: 'regrouper', ch: 5, label: 'regrouper', g: '⧉', chips: [] },
    { id: 'construire', ch: 5, label: 'construire', g: '✚', chips: [] },
    { id: 'trier', ch: 5, label: 'trier', g: '↕', chips: ['.sort(', '=>', '.reverse('] },
    { id: 'fnjs', ch: 6, label: 'les fonctions de JavaScript', g: 'ƒ', chips: ['.toUpperCase(', '.toLowerCase(', '.includes(', '.slice(', '.split(', '.trim(', 'Number(', 'String('] },
    { id: 'fonction', ch: 6, label: 'écrire une fonction', g: 'ƒ(', chips: ['function'] },
    { id: 'return', ch: 6, label: 'return', g: '↩', chips: ['return'] },
    { id: 'portee', ch: 6, label: 'ce qu’une fonction voit', g: '◌', chips: [] },
    { id: 'fleche', ch: 6, label: 'fléchées, map et filter', g: '⇒', chips: ['=>', '.map(', '.filter('] },
    { id: 'revision', ch: 7, label: 'tout ensemble', g: '✓', chips: [] },
    { id: 'dom', ch: 8, label: 'lire et modifier la page', g: '<>', chips: ['document.querySelector(', '.textContent', '.classList.add(', 'document.createElement(', '.appendChild('] },
    { id: 'evenements', ch: 8, label: 'réagir à un clic', g: '☝', chips: ['.addEventListener(', '"click"', '"input"', '.value', 'Number('] }
  ];
  var notionById = {};
  NOTIONS.forEach(function (n) { notionById[n.id] = n; });

  function chapter(n) { return CHAPTERS.filter(function (c) { return c.n === n; })[0]; }
  function defaults(def, ch) {
    var c = chapter(ch);
    if (!def.compare && c) def.compare = c.compare === 'html' && def.page === undefined ? 'lines' : c.compare;
    rulesFromAsk(def);
    return def;
  }
  /* What the output cannot check, read from the wording of the task itself: « Écris une fonction nom(…) »
     asks for that function, « qui renvoie » for a return, « sans Math.max » forbids it, « avec map » asks
     for it. */
  function rulesFromAsk(def) {
    var ask = String(def.ask || ''), m = /[ÉE]cris une fonction ([\w$]+)\s*\(/.exec(ask);
    if (def.kind && !{ write: 1, repair: 1, complete: 1 }[def.kind]) return;
    def.must = def.must || [];
    def.mustNot = def.mustNot || [];
    if (m) {
      def.must.push({ re: new RegExp('(function\\s+' + m[1] + '\\s*\\(|\\b(const|let)\\s+' + m[1] + '\\s*=)'), text: 'La consigne demande d’écrire la fonction <code>' + m[1] + '()</code> : déclare-la avec <code>function ' + m[1] + '(…) { … }</code>, puis appelle-la.' });
      if (/qui renvoie/.test(ask)) def.must.push({ re: /\breturn\b|=>\s*[^{\s]/, text: 'La fonction doit <b>renvoyer</b> son résultat avec <code>return</code>, pas l’afficher : c’est le programme qui l’affiche.' });
    }
    if (/^Avec switch\b/.test(ask)) def.must.push({ re: /\bswitch\s*\(/, text: 'La consigne demande d’utiliser <code>switch</code>.' });
    var w = /\bavec (map|filter|for … of|for\.\.\.of)\b/.exec(ask);
    if (w && w[1] === 'map') def.must.push({ re: /\.map\s*\(/, text: 'La consigne demande d’utiliser <code>map</code>.' });
    if (w && w[1] === 'filter') def.must.push({ re: /\.filter\s*\(/, text: 'La consigne demande d’utiliser <code>filter</code>.' });
    var no = /\(?sans (Math\.max|Math\.min|includes|indexOf|sort|reduce|join|map|filter)\b\)?/.exec(ask);
    if (no) def.mustNot.push({ re: new RegExp(no[1].replace('.', '\\.').replace(/^(includes|indexOf|sort|reduce|join|map|filter)$/, '\\.$1') + '\\s*\\('), text: 'La consigne demande de le faire sans <code>' + no[1] + '()</code> : écris la boucle toi-même.' });
  }

  function level(def) {
    def.kind = 'level';
    def.steps = def.steps || {};
    def.lessons = def.lessons || {};
    Object.keys(def.steps).forEach(function (k) {
      var s = def.steps[k];
      s.id = k;
      defaults(s, def.chapter);
    });
    levels.push(def);
    byId[def.id] = def;
    return def;
  }
  function mastery(def) {
    def.kind = 'mastery';
    def.draw = def.draw || 3;
    (def.pool || []).forEach(function (q, i) { q.ref_id = def.id + '/' + (i + 1); defaults(q, def.chapter); });
    levels.push(def);
    byId[def.id] = def;
    return def;
  }
  /* The final test draws from every mastery pool, `perChapter` questions of each chapter, timed. */
  function final(def) {
    def.kind = 'final';
    def.pool = [];
    levels.forEach(function (lv) { if (lv.kind === 'mastery') lv.pool.forEach(function (q) { def.pool.push(Object.assign({ chapter: lv.chapter }, q)); }); });
    def.draw = Object.keys(def.perChapter).reduce(function (a, k) { return a + def.perChapter[k]; }, 0);
    levels.push(def);
    byId[def.id] = def;
    return def;
  }
  /* A « lecture éclair »: not a ticket, never sent; the game keeps its best score. */
  function flash(def) { def.kind = 'flash'; def.draw = def.draw || 8; def.seconds = def.seconds || 120; flashes.push(def); byId[def.id] = def; return def; }

  /* The notebook (« Mon carnet », carnet/chapitre*.js): one fiche per notion - the rule, what to remember,
     an example the game runs, the traps - and one entry per function or method of JavaScript, filed
     under the notion that introduces it. A fiche shows once its notion is « vue », a function once its
     notion is. */
  var fiches = {}, fns = {};
  function fiche(def) { fiches[def.notion] = def; return def; }
  function fn(def) { fns[def.name] = def; return def; }

  /* The written hints a measured step may give: one for a step answered by touch, two (a method, then a
     skeleton) for a program to complete, repair or write - a reminder draws its own, always two. */
  var ONE = { choose: 1, value: 1, trace: 1, cases: 1, aim: 1, aimw: 1 };
  var TWO = { complete: 1, repair: 1, write: 1, recall: 1 };
  function measured(step) { return !!(ONE[step.kind] || TWO[step.kind]); }
  function hintsOf(step) { return ONE[step.kind] ? 1 : (TWO[step.kind] ? 2 : 0); }

  /* The words of the bar, for the notions seen: the level's own first, then the others. */
  function chipsFor(seen, first) {
    var out = [], have = {};
    function add(w) { if (!have[w]) { have[w] = 1; out.push(w); } }
    (first || []).forEach(function (id) { if (seen[id] && notionById[id]) notionById[id].chips.forEach(add); });
    NOTIONS.forEach(function (n) { if (seen[n.id]) n.chips.forEach(add); });
    return out;
  }
  /* The name a chip of a function gives its notebook entry: « .push( » and « Math.max( » are « push » and
     « Math.max ». */
  function fnName(chip) { return String(chip).replace(/^\./, '').replace(/\($/, ''); }

  root.JPPContent = {
    level: level,
    mastery: mastery,
    final: final,
    flash: flash,
    fiche: fiche,
    fn: fn,
    ficheOf: function (notion) { return fiches[notion] || null; },
    fns: function () { return Object.keys(fns).sort(function (a, b) { return a.toLowerCase() < b.toLowerCase() ? -1 : 1; }).map(function (k) { return fns[k]; }); },
    fnName: fnName,
    get: function (id) { return byId[id] || null; },
    all: function () { return levels.slice(); },
    flashes: function () { return flashes.slice(); },
    chapters: CHAPTERS,
    chapter: chapter,
    notions: NOTIONS,
    notion: function (id) { return notionById[id] || null; },
    chipsFor: chipsFor,
    measured: measured,
    hintsOf: hintsOf
  };
})(typeof globalThis !== 'undefined' ? globalThis : window);
