/* JavaScript pas à pas — the engine (design/validated/serious-games-javascript-pas-a-pas.md §6): runs the
   student's program in the frame on the game's interpreter (jsi.js, global JPPJs), on the visible case and
   on the hidden ones, and compares what it prints with what the reference prints.

   A program never starts from nowhere: the variables the game prepares (`vars`, a plain JS object) are
   declared with let on a line of their own, before the student's, which the game draws pretty printed and
   greyed above the editor (`prepared()`). Line numbers are the student's own: their first line is line 1,
   whatever the case, so a message naming a line names the same line on every case.

   A program of chapter 8 runs in a page (`page`: its HTML) and may be sent events (`events`: clicks and
   typing, in order); what it is checked on is then the page it leaves, not what it printed.

   JPPEngine.run(code, vars, {page, events, maxSteps, trace})
                                              → { output, console, errors: [{level, name, message, line, fr, raw}], fatal, trace, page }
   JPPEngine.check(def, code)                 → { passed, failed, criteria, error, deliverable, ir }
   JPPEngine.expected(def, c)                 → the reference's output on a case
   JPPEngine.steps(code, vars, {page, events}) → the step through: [{ line, vars }], outputAt(k), final run
   JPPEngine.traceRows(def)                   → the rows of a « Suivre » table: the watched variables after
                                                each passage on line `after` of the snippet
   JPPEngine.literal(value) · prepared(vars) · norm(output, mode) · tokens(code)
*/
(function (root) {
  'use strict';
  var J = root.JPPJs;
  var MAX_STEPS = 60000;

  /* ——— JavaScript literals of the prepared variables ——— */
  var KEY = /^[A-Za-z_$][\w$]*$/;
  function str(s) { return JSON.stringify(String(s)); }
  function isList(v) { return Array.isArray(v); }
  function key(k) { return KEY.test(k) ? k : str(k); }
  function compact(v) {
    if (v === undefined) return 'undefined';
    if (v === null) return 'null';
    if (v === true) return 'true';
    if (v === false) return 'false';
    if (typeof v === 'number') return Object.is(v, -0) ? '-0' : String(v);
    if (typeof v === 'string') return str(v);
    if (isList(v)) return '[' + v.map(compact).join(', ') + ']';
    var ks = Object.keys(v);
    return ks.length ? '{ ' + ks.map(function (k) { return key(k) + ': ' + compact(v[k]); }).join(', ') + ' }' : '{}';
  }
  /* Pretty printed for the grey lines: one element per line once the compact form is too wide. */
  function pretty(v, indent) {
    var c = compact(v);
    if (c.length + indent.length <= 44 || v === null || typeof v !== 'object') return c;
    var pad = indent + '  ';
    var items = isList(v) ? v.map(function (x) { return pad + pretty(x, pad); })
      : Object.keys(v).map(function (k) { return pad + key(k) + ': ' + pretty(v[k], pad); });
    return (isList(v) ? '[' : '{') + '\n' + items.join(',\n') + '\n' + indent + (isList(v) ? ']' : '}');
  }
  function names(vars) { return Object.keys(vars || {}); }
  function declarations(vars) { return names(vars).map(function (k) { return 'let ' + k + ' = ' + compact(vars[k]) + ';'; }).join(' '); }
  /* The grey lines, as the student reads them. */
  function prepared(vars) {
    var out = [];
    names(vars).forEach(function (k) { pretty(vars[k], '').split('\n').forEach(function (l, i) { out.push((i ? '' : 'let ' + k + ' = ') + l); }); out[out.length - 1] += ';'; });
    return out;
  }

  /* ——— Running ——— */
  function source(code, vars) { return declarations(vars) + '\n' + String(code || ''); }
  function shiftLine(n) { return n > 1 ? n - 1 : 1; }
  function run(code, vars, opts) {
    opts = opts || {};
    var r = J.run({ code: source(code, vars), maxSteps: opts.maxSteps || MAX_STEPS, trace: !!opts.trace, page: opts.page, events: opts.events, tail: opts.tail });
    r.errors = r.errors.map(function (e) {
      var line = shiftLine(e.line);
      return { level: e.level, name: e.name, message: e.message, line: line, fr: (e.line ? 'Ligne ' + line + ' : ' : '') + (e.fr || ''), raw: e.name + ': ' + e.message };
    });
    return r;
  }

  /* ——— Comparing outputs ———
     « lines »: line by line, trailing spaces and empty last lines ignored (every chapter but the last);
     « html »: the page left by the program, whitespace between tags ignored, the rest collapsed;
     « words »: whitespace does not count (a cell of a table of cases). */
  function norm(s, mode) {
    s = String(s == null ? '' : s).replace(/\r\n?/g, '\n');
    if (mode === 'lines') return s.split('\n').map(function (l) { return l.replace(/[ \t]+$/, ''); }).join('\n').replace(/\n+$/, '').replace(/^\n+/, '');
    if (mode === 'html') return s.replace(/>\s+/g, '>').replace(/\s+</g, '<').replace(/\s+/g, ' ').trim();
    return s.trim().split(/\s+/).filter(Boolean).join(' ');
  }
  function same(a, b, mode) { return norm(a, mode) === norm(b, mode); }
  function shownOut(s, mode) {
    var n = norm(s, mode);
    if (!n) return '<i>rien</i>';
    if (n.length > 200) n = n.slice(0, 200) + ' …';
    return '<code class="o">' + esc(n) + '</code>';
  }
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

  function caseLabel(c, def) {
    if (c.label) return c.label;
    var base = def.vars || {}, diff = names(c.vars).filter(function (k) { return compact(c.vars[k]) !== compact(base[k]); });
    var keys = diff.length ? diff : names(c.vars);
    var text = keys.map(function (k) { return k + ' = ' + compact(c.vars[k]); }).join(', ');
    if (!text && c.events) text = c.events.map(function (e) { return e.type + ' ' + e.target + (e.value !== undefined ? ' « ' + e.value + ' »' : ''); }).join(', ');
    return text.length > 60 ? text.slice(0, 57) + '…' : text;
  }
  /* The cases of a program: the visible one, then the hidden ones, each a variation of the visible one -
     other prepared values, another page, other events. */
  function casesOf(def) {
    var visible = { vars: def.vars || {}, page: def.page, events: def.events, visible: true };
    return [visible].concat((def.hidden || []).map(function (h) {
      return { vars: Object.assign({}, def.vars || {}, h.vars || {}), page: h.page !== undefined ? h.page : def.page, events: h.events !== undefined ? h.events : def.events, label: h.label };
    }));
  }
  function modeOf(def) { return def.page !== undefined ? 'html' : (def.compare || 'lines'); }
  var expectedCache = {};
  function expected(def, c) {
    c = c && c.vars ? c : { vars: c || def.vars || {}, page: def.page, events: def.events };
    var k = def.ref + '\u0000' + declarations(c.vars) + '\u0000' + (c.page || '') + '\u0000' + JSON.stringify(c.events || []);
    if (!(k in expectedCache)) expectedCache[k] = run(def.ref, c.vars, { page: c.page, events: c.events }).output;
    return expectedCache[k];
  }

  /* The misconceptions any exercise may show, recognised in the code or in what it printed. An exercise
     adds its own (`ir`: a regular expression on the code, or a test on the output, and the sentence). */
  var GENERIC = [
    { re: /\b(?:if|while)\s*\((?:[^()]|\([^()]*\))*?[^=!<>]=[^=>](?:[^()]|\([^()]*\))*\)/, text: 'Dans une condition, <code>=</code> range une valeur, et la condition devient presque toujours vraie : pour comparer, c’est <code>===</code>.' },
    { re: /\.length\s*\(/, text: '<code>length</code> est une propriété, pas une fonction : <code>t.length</code>, sans parenthèses.' },
    { re: /<=\s*[\w$.]+\.length\b/, text: 'Les cases vont de 0 à <code>t.length - 1</code> : avec <code>&lt;= t.length</code>, le dernier tour lit une case qui n’existe pas (<code>undefined</code>).' },
    { re: /\[\s*[\w$.]+\.length\s*\]/, text: 'La dernière case d’un tableau est <code>t[t.length - 1]</code> : les cases commencent à 0.' },
    { out: function (o) { return /\[object Object\]/.test(o); }, text: 'Un objet collé à un texte s’affiche <code>[object Object]</code> : affiche une de ses propriétés (<code>e.nom</code>).' },
    { out: function (o) { return /\bNaN\b/.test(o); }, text: '<code>NaN</code> veut dire « pas un nombre » : un calcul a reçu <code>undefined</code>, ou un texte qui n’est pas un nombre.' },
    { out: function (o) { return /\bundefined\b/.test(o); }, text: '<code>undefined</code> s’affiche : une variable sans valeur, une case ou une clé qui n’existe pas, ou une fonction sans <code>return</code>.' },
    { re: /"[^"\n]*"\s*\+\s*[\w$.]+\s*\+\s*[\w$.]+[^"\n]*;/, out: function (o) { return true; }, text: 'Après un texte, <code>+</code> colle au lieu d’additionner : <code>"Total : " + a + b</code> colle a puis b. Mets le calcul entre parenthèses : <code>"Total : " + (a + b)</code>.' }
  ];
  function irFor(def, code, out) {
    var list = (def.ir || []).concat(GENERIC);
    for (var i = 0; i < list.length; i++) {
      var m = list[i];
      try {
        if (m.re && m.out) { if (m.re.test(code) && m.out(norm(out, modeOf(def)), code)) return m.text; continue; }
        if ((m.re && m.re.test(code)) || (m.out && m.out(norm(out, modeOf(def)), code))) return m.text;
      } catch (e) { /* a broken test says nothing */ }
    }
    return '';
  }

  /* A program measured on every case. A program that does not even run on the visible case is not a
     delivery (`deliverable: false`): its error is shown and nothing is sent. */
  function check(def, code) {
    var mode = modeOf(def), criteria = [], cases = casesOf(def), first = null;
    if (!String(code || '').trim()) return { passed: false, failed: ['Programme vide'], criteria: [{ label: 'Cas visible', ok: false, detail: 'Ton programme est vide.' }], deliverable: false };
    for (var i = 0; i < cases.length; i++) {
      var c = cases[i], r = run(code, c.vars, { page: c.page, events: c.events }), exp = expected(def, c);
      var label = c.visible ? 'Cas visible' : 'Cas caché ' + i;
      if (c.visible && r.fatal) {
        return { passed: false, failed: ['Erreur JavaScript'], deliverable: false, error: r.errors[0], run: r, criteria: [] };
      }
      var crit = { label: label, ok: true, detail: '', got: r.output, exp: exp, hidden: !c.visible };
      var desc = c.visible ? '' : ' (avec <code>' + esc(caseLabel(c, def)) + '</code>)';
      if (r.errors.length) {
        crit.ok = false;
        var e = r.errors[0];
        crit.detail = (r.fatal ? 'Ton programme s’arrête sur une erreur' : 'Le jeu signale un avertissement') + desc + ' : <span class="raw">' + esc(e.raw) + '</span> ' + esc(e.fr) + (r.fatal ? '' : ' Un programme qui reçoit un avertissement n’est pas réussi.');
      } else if (!same(r.output, exp, mode)) {
        crit.ok = false;
        var what = mode === 'html' ? 'laisse la page ainsi : ' : 'affiche ';
        crit.detail = c.visible
          ? 'Ton programme ' + what + shownOut(r.output, mode) + ' ; attendu : ' + shownOut(exp, mode) + '.'
          : 'Le cas visible passe, mais sur un autre cas ton programme se trompe' + desc + ' : il ' + what + shownOut(r.output, mode) + ' au lieu de ' + shownOut(exp, mode) + '.';
      } else crit.detail = c.visible ? 'Exactement ce qui est attendu.' : 'Juste' + desc + '.';
      if (!crit.ok && !first) { first = crit; crit.ir = irFor(def, code, r.output); }
      criteria.push(crit);
    }
    // What the output cannot show: « écris une fonction », « avec map »… (`must`: a regular expression on
    // the code and the sentence that says what is missing).
    (def.mustNot || []).forEach(function (m) {
      if (!m.re.test(String(code))) return;
      var crit = { label: 'Consigne', ok: false, detail: m.text };
      if (!first) first = crit;
      criteria.push(crit);
    });
    (def.must || []).forEach(function (m) {
      if (m.re.test(String(code))) return;
      var crit = { label: 'Consigne', ok: false, detail: m.text };
      if (!first) first = crit;
      criteria.push(crit);
    });
    var failed = criteria.filter(function (x) { return !x.ok; }).map(function (x) { return x.label; });
    return { passed: !failed.length, failed: failed, criteria: criteria, deliverable: true, ir: first ? first.ir : '' };
  }

  /* ——— The step through ——— */
  function steps(code, vars, opts) {
    opts = opts || {};
    var limit = opts.limit || 600;
    var full = J.run({ code: source(code, vars), trace: true, maxSteps: limit, page: opts.page, events: opts.events });
    full.errors = run(code, vars, { page: opts.page, events: opts.events, maxSteps: limit }).errors;
    var list = [];
    full.trace.forEach(function (t) { if (t.line > 1) list.push({ line: t.line - 1, vars: t.vars, out: t.out }); });
    return {
      list: list,
      cut: full.steps >= limit,
      final: { output: full.console, page: full.page, errors: full.errors, fatal: full.fatal },
      outputAt: function (i) { return list[i] ? full.console.slice(0, list[i].out) : full.console; }
    };
  }
  function bare(v) { v = String(v == null ? '' : v).trim(); if (/^"[\s\S]*"$/.test(v)) { try { v = JSON.parse(v); } catch (e) { v = v.slice(1, -1); } } return v; }
  /* The rows of a « Suivre » table: after each passage on line `after` of the snippet, the watched
     variables. The interpreter records the state *before* each statement, so a probe statement is slipped
     in on its own line right after line `after`: the state before the probe is the state after that line,
     before a for loop's step moves its counter. */
  function traceRows(def) {
    var lines = String(def.code).split('\n');
    lines.splice(def.after, 0, '0;');
    var r = J.run({ code: source(lines.join('\n'), def.vars || {}), trace: true, maxSteps: 5000, page: def.page, events: def.events }), rows = [], probe = def.after + 2;
    r.trace.forEach(function (t) {
      if (t.line !== probe) return;
      rows.push(def.watch.map(function (w) { return t.vars[w] === undefined ? null : bare(t.vars[w]); }));
    });
    return rows;
  }
  /* A « Suivre » of the other kind: what the program prints for each value of one variable. */
  function caseRows(def) {
    return def.values.map(function (v) { var o = {}; o[def.var] = v; return norm(run(def.code, Object.assign({}, def.vars || {}, o)).output, 'words'); });
  }
  function sameAnswer(a, b) {
    var f = function (s) { return bare(String(s)).replace(/^'([\s\S]*)'$/, '$1').replace(/,/g, '.').replace(/\s+/g, ' ').trim().toLowerCase(); };
    return f(a) === f(b);
  }

  root.JPPEngine = {
    ready: function () { return Promise.resolve(); },
    run: run,
    check: check,
    expected: expected,
    steps: steps,
    traceRows: traceRows,
    /* What a « Prédire » expects: the code's output, line by line (or the page it leaves). */
    printed: function (def) {
      var r = run(def.code, def.vars || {}, { page: def.page, events: def.events, tail: def.expr ? 'console.log(' + def.expr + ');' : null });
      return norm(def.page !== undefined && !def.expr ? r.output : r.console, def.page !== undefined && !def.expr ? 'html' : 'lines');
    },
    predictMode: function (def) { return def.page !== undefined && !def.expr ? 'html' : 'lines'; },
    caseRows: caseRows,
    sameAnswer: sameAnswer,
    literal: compact,
    prepared: prepared,
    declarations: declarations,
    casesOf: casesOf,
    caseLabel: caseLabel,
    modeOf: modeOf,
    norm: norm,
    same: same,
    tokens: function (code) { return J.tokens(code); },
    esc: esc
  };
})(typeof globalThis !== 'undefined' ? globalThis : window);
