/* JavaScript pas à pas — the JavaScript interpreter written for the game
   (design/validated/serious-games-javascript-pas-a-pas.md §6).

   The student's program is never handed to the browser's own JavaScript: a loop that never ends would
   freeze the page, and neither the step through nor the table of a loop's turns could be drawn. acorn
   (vendor/acorn.min.js, MIT) reads the program; this file walks the tree it gives, one statement at a
   time, counting the steps, recording the variables before each statement when asked, and stopping a
   program that runs too long. The language is the part of JavaScript the game teaches - let and const,
   functions and arrows, conditions, loops, arrays, objects, strings, Math, console.log - in strict mode,
   plus a small page (the DOM of chapter 8). What it does not know is refused with a clear message,
   never guessed. The bench replays every reference program on Node to check this file prints exactly
   what real JavaScript prints (bench-node.js).

   Two things are refused on purpose, the user's decisions of 2026-12-05: `var` (an error: let or const),
   and `==` / `!=` (a warning, which fails a check: === and !==).

   JPPJs.run({ code, maxSteps, trace, page, events, tail })
     → { output, errors: [{ level, name, message, line, fr }], fatal, trace: [{ line, vars }], steps,
         page: the page's HTML after the program and the events, console: what console.log printed }
   JPPJs.tokens(code) → [{ type, text }], the whole text cut for highlighting (never throws)
   JPPJs.inspect(value) · JPPJs.literal(value)
*/
(function (root) {
  'use strict';

  /* ——— Values ———
     Numbers, strings, booleans, null and undefined are JavaScript's own; an array is a native array; an
     object is a native object without a prototype (so that no student property ever reaches Object's).
     A function is a Fn, a page element an El, a namespace of built-ins (Math, console…) an NS. */
  function Fn(o) { for (var k in o) this[k] = o[k]; }
  function NS(name, members) { this.name = name; this.members = members; }
  function Thrown(err) { this.err = err; }
  var STOP = { stop: true };
  function obj() { return Object.create(null); }
  function isObj(v) { return v !== null && typeof v === 'object' && Object.getPrototypeOf(v) === null; }
  function own(o, k) { return Object.prototype.hasOwnProperty.call(o, k); }
  function builtin(name, fn, arity) { return new Fn({ name: name, builtin: fn, arity: arity || 0 }); }

  var R = null; // the run in progress

  function jsError(name, message, line, extra) {
    var e = { name: name, message: message, line: line || (R && R.line) || 0 };
    if (extra) for (var k in extra) e[k] = extra[k];
    return new Thrown(e);
  }
  function typeErr(message) { return jsError('TypeError', message); }

  /* ——— Conversions, as JavaScript does them ——— */
  function typeOf(v) {
    if (v === null) return 'object';
    if (v instanceof Fn) return 'function';
    var t = typeof v;
    return t === 'object' ? 'object' : t;
  }
  function toStr(v) {
    if (typeof v === 'string') return v;
    if (typeof v === 'number' || typeof v === 'boolean') return String(v);
    if (v === null) return 'null';
    if (v === undefined) return 'undefined';
    if (Array.isArray(v)) return v.map(function (x) { return x === null || x === undefined ? '' : toStr(x); }).join(',');
    if (v instanceof Fn) return v.node ? R.src.slice(v.node.start, v.node.end) : 'function ' + v.name + '() { [native code] }';
    if (v instanceof El) return '[object HTML' + elKind(v) + 'Element]';
    if (isObj(v) && v.__error) return toStr(v.name) + ': ' + toStr(v.message);
    return '[object Object]';
  }
  function toNum(v) {
    if (typeof v === 'number') return v;
    if (typeof v === 'string' || typeof v === 'boolean') return Number(v);
    if (v === null) return 0;
    if (v === undefined) return NaN;
    if (Array.isArray(v)) return Number(toStr(v));
    return NaN;
  }
  function toPrim(v) { return v !== null && typeof v === 'object' || v instanceof Fn ? toStr(v) : v; }
  function looseEq(a, b) {
    if ((a === null || a === undefined) && (b === null || b === undefined)) return true;
    if (a === null || a === undefined || b === null || b === undefined) return false;
    var ta = typeof a, tb = typeof b;
    if (ta === tb && ta !== 'object') return a === b;
    if (ta === 'object' && tb === 'object') return a === b;
    if (ta === 'boolean') return looseEq(Number(a), b);
    if (tb === 'boolean') return looseEq(a, Number(b));
    if (ta === 'object' || a instanceof Fn) return looseEq(toPrim(a), b);
    if (tb === 'object' || b instanceof Fn) return looseEq(a, toPrim(b));
    return toNum(a) === toNum(b);
  }
  function propKey(v) { return typeof v === 'number' ? String(v) : toStr(v); }
  function isIndex(k) { return /^(0|[1-9]\d*)$/.test(k) && Number(k) < 4294967295; }

  /* ——— What console.log prints: Node's util.inspect, for the values the game knows ——— */
  function strEscape(s) {
    var q = "'";
    if (s.indexOf("'") !== -1) {
      if (s.indexOf('"') === -1) q = '"';
      else if (s.indexOf('`') === -1 && s.indexOf('${') === -1) q = '`';
    }
    var out = '';
    for (var i = 0; i < s.length; i++) {
      var c = s[i], code = s.charCodeAt(i);
      if (c === q || c === '\\') out += '\\' + c;
      else if (c === '\n') out += '\\n';
      else if (c === '\t') out += '\\t';
      else if (c === '\r') out += '\\r';
      else if (c === '\b') out += '\\b';
      else if (c === '\f') out += '\\f';
      else if (c === '\v') out += '\\v';
      else if (code < 0x20 || code === 0x7f) out += '\\x' + ('0' + code.toString(16).toUpperCase()).slice(-2);
      else out += c;
    }
    return q + out + q;
  }
  function numStr(n) { return n === 0 && 1 / n < 0 ? '-0' : String(n); }
  var KEY_RE = /^[a-zA-Z_][a-zA-Z_0-9]*$/;
  function inspect(v) {
    var ctx = { indentationLvl: 0, currentDepth: 0, seen: [], breakLength: 80, depth: 2 };
    return formatValue(ctx, v, 0);
  }
  function formatValue(ctx, v, depth) {
    if (v === undefined) return 'undefined';
    if (v === null) return 'null';
    if (typeof v === 'string') return strEscape(v);
    if (typeof v === 'number') return numStr(v);
    if (typeof v === 'boolean') return String(v);
    if (v instanceof Fn) return '[Function' + (v.name ? ': ' + v.name : ' (anonymous)') + ']';
    if (v instanceof NS) return 'Object [' + v.name + ']';
    if (v instanceof El) return elOpenTag(v);
    if (isObj(v) && v.__error) return toStr(v);
    if (ctx.seen.indexOf(v) !== -1) return '[Circular *1]';
    var list = Array.isArray(v);
    if (depth > ctx.depth) return list ? '[Array]' : '[Object]';
    ctx.seen.push(v);
    ctx.currentDepth = depth;
    var output = [], braces = list ? ['[', ']'] : ['{', '}'], more = 0;
    if (list) {
      var n = Math.min(v.length, 100);
      for (var i = 0; i < n; i++) {
        if (!(i in v)) { var j = i; while (j < v.length && !(j in v)) j++; output.push('<' + (j - i) + ' empty item' + (j - i > 1 ? 's' : '') + '>'); i = j - 1; continue; }
        ctx.indentationLvl += 2;
        output.push(formatValue(ctx, v[i], depth + 1));
        ctx.indentationLvl -= 2;
      }
      if (v.length > 100) { more = v.length - 100; output.push('... ' + more + ' more item' + (more > 1 ? 's' : '')); }
    } else {
      Object.keys(v).forEach(function (k) {
        ctx.indentationLvl += 2;
        var s = formatValue(ctx, v[k], depth + 1);
        ctx.indentationLvl -= 2;
        output.push((KEY_RE.test(k) ? k : strEscape(k)) + ': ' + s);
      });
    }
    ctx.seen.pop();
    if (!output.length) return braces[0] + braces[1];
    return reduceToSingleString(ctx, output, braces, list, depth, v, more);
  }
  function groupArrayElements(ctx, output, value, more) {
    var totalLength = 0, maxLength = 0, i, outputLength = output.length;
    if (more) outputLength--;
    var separatorSpace = 2, dataLen = new Array(outputLength);
    for (i = 0; i < outputLength; i++) {
      var len = output[i].length;
      dataLen[i] = len;
      totalLength += len + separatorSpace;
      if (maxLength < len) maxLength = len;
    }
    var actualMax = maxLength + separatorSpace;
    if (actualMax * 3 + ctx.indentationLvl < ctx.breakLength && (totalLength / actualMax > 5 || maxLength <= 6)) {
      var approxCharHeights = 2.5, averageBias = Math.sqrt(actualMax - totalLength / output.length), biasedMax = Math.max(actualMax - 3 - averageBias, 1);
      var columns = Math.min(Math.round(Math.sqrt(approxCharHeights * biasedMax * outputLength) / biasedMax), Math.floor((ctx.breakLength - ctx.indentationLvl) / actualMax), 3 * 4, 15);
      if (columns <= 1) return output;
      var tmp = [], maxLineLength = [];
      for (i = 0; i < columns; i++) {
        var lineLength = 0;
        for (var j = i; j < output.length; j += columns) if (dataLen[j] > lineLength) lineLength = dataLen[j];
        maxLineLength.push(lineLength + separatorSpace);
      }
      var padStart = true;
      for (i = 0; i < output.length; i++) { if (typeof value[i] !== 'number') { padStart = false; break; } }
      for (i = 0; i < outputLength; i += columns) {
        var max = Math.min(i + columns, outputLength), str = '', k = i;
        for (; k < max - 1; k++) {
          var cell = output[k] + ', ', padding = maxLineLength[k - i];
          str += padStart ? pad(cell, padding, true) : pad(cell, padding, false);
        }
        if (padStart) str += pad(output[k], maxLineLength[k - i] - separatorSpace, true);
        else str += output[k];
        tmp.push(str);
      }
      if (more) tmp.push(output[outputLength]);
      output = tmp;
    }
    return output;
  }
  function pad(s, n, start) { while (s.length < n) s = start ? ' ' + s : s + ' '; return s; }
  function reduceToSingleString(ctx, output, braces, list, depth, value, more) {
    var entries = output.length;
    if (list && entries > 6) output = groupArrayElements(ctx, output, value, more);
    if (ctx.currentDepth - depth < 3 && entries === output.length) {
      var start = output.length + ctx.indentationLvl + braces[0].length + 10;
      if (belowBreak(ctx, output, start)) {
        var joined = output.join(', ');
        if (joined.indexOf('\n') === -1) return braces[0] + ' ' + joined + ' ' + braces[1];
      }
    }
    var ind = '\n' + new Array(ctx.indentationLvl + 1).join(' ');
    return braces[0] + ind + '  ' + output.join(',' + ind + '  ') + ind + braces[1];
  }
  function belowBreak(ctx, output, start) {
    var total = output.length + start;
    if (total + output.length > ctx.breakLength) return false;
    for (var i = 0; i < output.length; i++) { total += output[i].length; if (total > ctx.breakLength) return false; }
    return true;
  }
  /* console.log(a, b…): util.format - a string as it is, the rest inspected, and the % patterns of a first
     string followed by other arguments. */
  function format(args) {
    var out = '', i = 0;
    if (typeof args[0] === 'string' && args.length > 1 && args[0].indexOf('%') !== -1) {
      var f = args[0], a = 1, last = 0;
      for (var p = 0; p < f.length - 1; p++) {
        if (f[p] !== '%') continue;
        var c = f[p + 1], rep = null;
        if (c === '%') { out += f.slice(last, p) + '%'; last = p + 2; p++; continue; }
        if (a >= args.length) continue;
        if (c === 's') rep = typeof args[a] === 'string' ? args[a] : (typeof args[a] === 'number' ? numStr(args[a]) : inspect(args[a]));
        else if (c === 'd') rep = numStr(typeof args[a] === 'object' && args[a] !== null ? NaN : toNum(args[a]));
        else if (c === 'i') rep = numStr(parseInt(toStr(args[a]), 10));
        else if (c === 'f') rep = numStr(parseFloat(toStr(args[a])));
        else if (c === 'o' || c === 'O' || c === 'j') rep = c === 'j' ? jsonStr(args[a]) : inspect(args[a]);
        else if (c === 'c') rep = '';
        if (rep === null) continue;
        out += f.slice(last, p) + rep; last = p + 2; p++; a++;
      }
      out += f.slice(last);
      i = a;
      for (; i < args.length; i++) out += ' ' + (typeof args[i] === 'string' ? args[i] : inspect(args[i]));
      return out;
    }
    return args.map(function (x) { return typeof x === 'string' ? x : inspect(x); }).join(' ');
  }
  function jsonStr(v, indent) {
    function enc(x, ind) {
      if (x === null) return 'null';
      if (typeof x === 'number') return isFinite(x) ? String(x) : 'null';
      if (typeof x === 'boolean') return String(x);
      if (typeof x === 'string') return JSON.stringify(x);
      if (x === undefined || x instanceof Fn) return undefined;
      var inner = ind + (indent || ''), sep = indent ? ',\n' + inner : ',', open = indent ? '\n' + inner : '', close = indent ? '\n' + ind : '';
      if (Array.isArray(x)) return x.length ? '[' + open + x.map(function (y) { var e = enc(y, inner); return e === undefined ? 'null' : e; }).join(sep) + close + ']' : '[]';
      if (isObj(x)) {
        var parts = [];
        Object.keys(x).forEach(function (k) { var e = enc(x[k], inner); if (e !== undefined) parts.push(JSON.stringify(k) + (indent ? ': ' : ':') + e); });
        return parts.length ? '{' + open + parts.join(sep) + close + '}' : '{}';
      }
      return '{}';
    }
    return enc(v, '');
  }

  /* The game's own way of showing a value (the grey lines, the step through, the tables): strings in
     double quotes, arrays and objects on one line. */
  function literal(v) {
    if (v === undefined) return 'undefined';
    if (v === null) return 'null';
    if (typeof v === 'string') return JSON.stringify(v);
    if (typeof v === 'number') return numStr(v);
    if (typeof v === 'boolean') return String(v);
    if (v instanceof Fn) return 'ƒ ' + (v.name || '') + '()';
    if (v instanceof El) return elOpenTag(v);
    if (v instanceof NS) return v.name;
    if (Array.isArray(v)) return '[' + v.map(literal).join(', ') + ']';
    if (isObj(v)) { var ks = Object.keys(v); return ks.length ? '{ ' + ks.map(function (k) { return (KEY_RE.test(k) ? k : JSON.stringify(k)) + ': ' + literal(v[k]); }).join(', ') + ' }' : '{}'; }
    return toStr(v);
  }

  /* ——— Scopes ——— */
  function Env(parent, fnScope) { this.vars = new Map(); this.parent = parent; this.fnScope = !!fnScope; }
  Env.prototype.declare = function (name, kind, value, init) { this.vars.set(name, { kind: kind, value: value, init: init !== false }); };
  Env.prototype.find = function (name) { for (var e = this; e; e = e.parent) { var b = e.vars.get(name); if (b) return b; } return null; };

  /* ——— The steps ——— */
  function snapshot(env) {
    var chain = [], out = {};
    for (var e = env; e; e = e.parent) chain.unshift(e);
    chain.forEach(function (e) {
      e.vars.forEach(function (b, name) {
        if (name.charAt(0) === '%') return;
        if (!b.init) { delete out[name]; return; }
        if (b.value instanceof Fn && b.kind === 'fn') return; // a declared function is not a variable to follow
        delete out[name];
        out[name] = literal(b.value);
      });
    });
    return out;
  }
  function step(line, env) {
    R.line = line;
    if (++R.steps > R.maxSteps) throw STOP;
    if (R.trace) R.trace.push({ line: line, vars: snapshot(env), out: R.outLen });
  }
  function lineOf(node) { return node.loc ? node.loc.start.line : R.line; }

  /* ——— Before running: what the game refuses ——— */
  var KNOWN = {
    Program: 1, ExpressionStatement: 1, BlockStatement: 1, EmptyStatement: 1, VariableDeclaration: 1, VariableDeclarator: 1, FunctionDeclaration: 1,
    ReturnStatement: 1, IfStatement: 1, ForStatement: 1, ForOfStatement: 1, ForInStatement: 1, WhileStatement: 1, DoWhileStatement: 1,
    BreakStatement: 1, ContinueStatement: 1, SwitchStatement: 1, SwitchCase: 1, ThrowStatement: 1,
    Identifier: 1, Literal: 1, TemplateLiteral: 1, TemplateElement: 1, ArrayExpression: 1, ObjectExpression: 1, Property: 1, SpreadElement: 1,
    FunctionExpression: 1, ArrowFunctionExpression: 1, UnaryExpression: 1, UpdateExpression: 1, BinaryExpression: 1, LogicalExpression: 1,
    AssignmentExpression: 1, ConditionalExpression: 1, CallExpression: 1, NewExpression: 1, MemberExpression: 1, ChainExpression: 1,
    SequenceExpression: 1, ThisExpression: 1, ArrayPattern: 1, ObjectPattern: 1, AssignmentPattern: 1, RestElement: 1
  };
  var REFUSED = {
    ClassDeclaration: 'les classes ne sont pas au programme de ce jeu', ClassExpression: 'les classes ne sont pas au programme de ce jeu',
    TryStatement: 'try … catch n\'est pas au programme de ce jeu', LabeledStatement: 'les étiquettes de boucle ne sont pas au programme de ce jeu',
    AwaitExpression: 'await n\'est pas au programme de ce jeu', YieldExpression: 'les générateurs ne sont pas au programme de ce jeu',
    TaggedTemplateExpression: 'cette forme de gabarit n\'est pas au programme de ce jeu', WithStatement: 'with est interdit en JavaScript strict',
    ImportExpression: 'import n\'est pas au programme de ce jeu', MetaProperty: 'cette forme n\'est pas au programme de ce jeu'
  };
  function precheck(ast) {
    var found = null, warn = null;
    (function walk(n) {
      if (found || !n || typeof n.type !== 'string') return;
      if (n.type === 'VariableDeclaration' && n.kind === 'var') { found = { name: 'Refusé', message: 'var est refusé dans ce jeu : déclare avec let ou const', line: lineOf(n), fr: 'var est l\'ancienne façon de déclarer une variable, et ses règles surprennent. Dans ce jeu, comme dans le JavaScript d\'aujourd\'hui, on écrit let (une variable qui change) ou const (une valeur fixe).' }; return; }
      if (REFUSED[n.type]) { found = { name: 'Refusé', message: REFUSED[n.type].charAt(0).toUpperCase() + REFUSED[n.type].slice(1), line: lineOf(n), fr: 'Le jeu ne connaît que le JavaScript qu\'il enseigne.' }; return; }
      if (!KNOWN[n.type]) { found = { name: 'Refusé', message: 'Cette instruction n\'est pas connue du jeu (' + n.type + ')', line: lineOf(n), fr: 'Le jeu ne connaît que le JavaScript qu\'il enseigne.' }; return; }
      if (n.type === 'FunctionDeclaration' || n.type === 'FunctionExpression' || n.type === 'ArrowFunctionExpression') {
        if (n.async || n.generator) { found = { name: 'Refusé', message: (n.async ? 'async' : 'function*') + ' n\'est pas au programme de ce jeu', line: lineOf(n), fr: 'Le jeu ne connaît que le JavaScript qu\'il enseigne.' }; return; }
      }
      if (n.type === 'BinaryExpression' && (n.operator === '==' || n.operator === '!=') && !warn) warn = { name: 'Avertissement', message: n.operator + ' compare après avoir converti les valeurs : écris ' + (n.operator === '==' ? '===' : '!=='), line: lineOf(n), fr: n.operator + ' convertit les deux côtés avant de comparer ("5" == 5 est vrai, 0 == "" aussi) : il cache des erreurs. On compare toujours avec ' + (n.operator === '==' ? '===' : '!==') + ', qui compare aussi le type.' };
      if (n.type === 'Literal' && n.regex) { found = { name: 'Refusé', message: 'Les expressions régulières ne sont pas au programme de ce jeu', line: lineOf(n), fr: 'Le jeu ne connaît que le JavaScript qu\'il enseigne.' }; return; }
      if (n.type === 'Literal' && typeof n.bigint === 'string') { found = { name: 'Refusé', message: 'Les BigInt ne sont pas au programme de ce jeu', line: lineOf(n), fr: 'Le jeu ne connaît que le JavaScript qu\'il enseigne.' }; return; }
      for (var k in n) {
        if (k === 'loc' || k === 'start' || k === 'end') continue;
        var c = n[k];
        if (Array.isArray(c)) c.forEach(walk); else if (c && typeof c.type === 'string') walk(c);
      }
    })(ast);
    return { error: found, warning: warn };
  }

  /* ——— Hoisting: a block's let, const and functions exist from its first line ——— */
  function hoist(body, env) {
    body.forEach(function (s) {
      if (s.type === 'VariableDeclaration') s.declarations.forEach(function (d) { patternNames(d.id).forEach(function (n) { env.declare(n, s.kind, undefined, false); }); });
      else if (s.type === 'FunctionDeclaration') env.declare(s.id.name, 'fn', makeFn(s, env), true);
    });
  }
  function patternNames(p) {
    if (p.type === 'Identifier') return [p.name];
    if (p.type === 'ArrayPattern') return p.elements.reduce(function (a, e) { return e ? a.concat(patternNames(e)) : a; }, []);
    if (p.type === 'ObjectPattern') return p.properties.reduce(function (a, pr) { return a.concat(patternNames(pr.type === 'RestElement' ? pr.argument : pr.value)); }, []);
    if (p.type === 'AssignmentPattern') return patternNames(p.left);
    if (p.type === 'RestElement') return patternNames(p.argument);
    return [];
  }
  function makeFn(node, env) {
    var name = node.id ? node.id.name : '';
    return new Fn({ name: name, node: node, params: node.params, body: node.body, env: env, arrow: node.type === 'ArrowFunctionExpression', expr: node.expression });
  }

  /* ——— Binding names ——— */
  function bindPattern(p, value, env, kind) {
    if (p.type === 'Identifier') {
      var b = env.vars.get(p.name);
      if (b) { b.value = value; b.init = true; b.kind = kind; } else env.declare(p.name, kind, value, true);
      return;
    }
    if (p.type === 'AssignmentPattern') return bindPattern(p.left, value === undefined ? evaluate(p.right, env) : value, env, kind);
    if (p.type === 'ArrayPattern') {
      if (value === null || value === undefined) throw typeErr(toStr(value) + ' is not iterable');
      var items = iterate(value);
      p.elements.forEach(function (e, i) {
        if (!e) return;
        if (e.type === 'RestElement') bindPattern(e.argument, items.slice(i), env, kind);
        else bindPattern(e, items[i], env, kind);
      });
      return;
    }
    if (p.type === 'ObjectPattern') {
      if (value === null || value === undefined) throw typeErr('Cannot destructure \'' + toStr(value) + '\' as it is ' + toStr(value) + '.');
      var used = [];
      p.properties.forEach(function (pr) {
        if (pr.type === 'RestElement') {
          var rest = obj();
          if (isObj(value)) Object.keys(value).forEach(function (k) { if (used.indexOf(k) === -1) rest[k] = value[k]; });
          return bindPattern(pr.argument, rest, env, kind);
        }
        var key = pr.computed ? propKey(evaluate(pr.key, env)) : (pr.key.type === 'Identifier' ? pr.key.name : String(pr.key.value));
        used.push(key);
        bindPattern(pr.value, getMember(value, key), env, kind);
      });
    }
  }
  function assignTo(target, value, env) {
    if (target.type === 'Identifier') {
      var b = env.find(target.name);
      if (!b) throw jsError('ReferenceError', target.name + ' is not defined', lineOf(target), { varName: target.name });
      if (!b.init) throw jsError('ReferenceError', 'Cannot access \'' + target.name + '\' before initialization', lineOf(target), { varName: target.name });
      if (b.kind === 'const') throw typeErr('Assignment to constant variable.');
      if (b.kind === 'builtin') throw typeErr('Assignment to constant variable.');
      b.value = value;
      return value;
    }
    if (target.type === 'MemberExpression') {
      var o = evaluate(target.object, env), k = target.computed ? propKey(evaluate(target.property, env)) : target.property.name;
      setMember(o, k, value, target);
      return value;
    }
    if (target.type === 'ArrayPattern' || target.type === 'ObjectPattern') {
      // [a, b] = [b, a]: the names already exist.
      var tmp = new Env(env);
      bindPattern(target, value, tmp, 'let');
      tmp.vars.forEach(function (bd, name) { assignTo({ type: 'Identifier', name: name, loc: target.loc }, bd.value, env); });
      return value;
    }
    throw jsError('SyntaxError', 'Invalid left-hand side in assignment', lineOf(target));
  }

  /* ——— Statements ——— */
  var BREAK = { brk: true }, CONTINUE = { cont: true };
  function Ret(v) { this.value = v; }
  function execBlock(body, env) {
    hoist(body, env);
    for (var i = 0; i < body.length; i++) {
      var r = exec(body[i], env);
      if (r) return r;
    }
    return undefined;
  }
  function exec(s, env) {
    switch (s.type) {
      case 'ExpressionStatement': step(lineOf(s), env); evaluate(s.expression, env); return;
      case 'EmptyStatement': return;
      case 'BlockStatement': return execBlock(s.body, new Env(env));
      case 'FunctionDeclaration': return;
      case 'VariableDeclaration': step(lineOf(s), env); declareAll(s, env); return;
      case 'ReturnStatement': step(lineOf(s), env); return new Ret(s.argument ? evaluate(s.argument, env) : undefined);
      case 'IfStatement':
        step(lineOf(s), env);
        if (evaluate(s.test, env)) return exec(s.consequent, env);
        if (s.alternate) return exec(s.alternate, env);
        return;
      case 'WhileStatement':
        for (;;) {
          step(lineOf(s), env);
          if (!evaluate(s.test, env)) return;
          var r1 = exec(s.body, env);
          if (r1 === BREAK) return;
          if (r1 instanceof Ret) return r1;
        }
      case 'DoWhileStatement':
        for (;;) {
          var r2 = exec(s.body, env);
          if (r2 === BREAK) return;
          if (r2 instanceof Ret) return r2;
          step(lineOf(s.test), env);
          if (!evaluate(s.test, env)) return;
        }
      case 'ForStatement': return execFor(s, env);
      case 'ForOfStatement': case 'ForInStatement': return execForEach(s, env);
      case 'BreakStatement': step(lineOf(s), env); return BREAK;
      case 'ContinueStatement': step(lineOf(s), env); return CONTINUE;
      case 'SwitchStatement': return execSwitch(s, env);
      case 'ThrowStatement':
        step(lineOf(s), env);
        var t = evaluate(s.argument, env);
        throw jsError(isObj(t) && t.__error ? toStr(t.name) : 'Uncaught', isObj(t) && t.__error ? toStr(t.message) : inspect(t), lineOf(s), { thrown: true });
    }
    throw jsError('Refusé', 'Cette instruction n\'est pas connue du jeu (' + s.type + ')', lineOf(s));
  }
  function declareAll(s, env) {
    s.declarations.forEach(function (d) {
      R.line = lineOf(d);
      var v = d.init ? evaluate(d.init, env) : undefined;
      if (d.init && d.id.type === 'Identifier' && v instanceof Fn && !v.name && !v.builtin) v.name = d.id.name;
      bindPattern(d.id, v, env, s.kind);
    });
  }
  function execFor(s, env) {
    var loopEnv = new Env(env), perIter = s.init && s.init.type === 'VariableDeclaration' && s.init.kind !== 'var' ? s.init : null;
    if (s.init) {
      if (s.init.type === 'VariableDeclaration') { hoist([s.init], loopEnv); declareAll(s.init, loopEnv); }
      else evaluate(s.init, loopEnv);
    }
    var iterEnv = copyEnv(loopEnv, env, perIter);
    for (;;) {
      if (s.test) { step(lineOf(s), iterEnv); if (!evaluate(s.test, iterEnv)) return; }
      else step(lineOf(s), iterEnv);
      var r = exec(s.body, iterEnv);
      if (r === BREAK) return;
      if (r instanceof Ret) return r;
      // let in a for header: each turn has its own binding, copied before the step (what closures keep)
      iterEnv = copyEnv(iterEnv, env, perIter);
      if (s.update) { R.line = lineOf(s); evaluate(s.update, iterEnv); }
    }
  }
  function copyEnv(from, parent, perIter) {
    if (!perIter) return from;
    var e = new Env(parent);
    from.vars.forEach(function (b, n) { e.vars.set(n, { kind: b.kind, value: b.value, init: b.init }); });
    return e;
  }
  function execForEach(s, env) {
    step(lineOf(s), env);
    var src = evaluate(s.right, env), items;
    if (s.type === 'ForOfStatement') {
      if (src === null || src === undefined || typeof src === 'number' || typeof src === 'boolean' || isObj(src) || src instanceof Fn) throw typeErr(describeValue(s.right, src) + ' is not iterable');
      items = iterate(src);
    } else {
      if (src === null || src === undefined) items = [];
      else if (Array.isArray(src) || typeof src === 'string') items = Object.keys(src);
      else if (isObj(src)) items = Object.keys(src);
      else items = [];
    }
    for (var i = 0; i < items.length; i++) {
      var it = new Env(env);
      if (s.left.type === 'VariableDeclaration') { var kind = s.left.kind; bindPattern(s.left.declarations[0].id, items[i], it, kind); }
      else assignTo(s.left, items[i], env);
      if (i > 0) step(lineOf(s), it);
      var r = exec(s.body, it);
      if (r === BREAK) return;
      if (r instanceof Ret) return r;
    }
  }
  function iterate(v) {
    if (Array.isArray(v)) return v.slice();
    if (typeof v === 'string') return Array.from(v);
    if (v && v.__nodeList) return v.slice();
    throw typeErr(toStr(v) + ' is not iterable');
  }
  function execSwitch(s, env) {
    step(lineOf(s), env);
    var v = evaluate(s.discriminant, env), inner = new Env(env), matched = -1, i;
    s.cases.forEach(function (c) { hoist(c.consequent, inner); });
    for (i = 0; i < s.cases.length; i++) { if (s.cases[i].test && evaluate(s.cases[i].test, inner) === v) { matched = i; break; } }
    if (matched === -1) for (i = 0; i < s.cases.length; i++) if (!s.cases[i].test) { matched = i; break; }
    if (matched === -1) return;
    for (i = matched; i < s.cases.length; i++) {
      var body = s.cases[i].consequent;
      for (var j = 0; j < body.length; j++) {
        var r = exec(body[j], inner);
        if (r === BREAK) return;
        if (r) return r;
      }
    }
  }

  /* ——— Expressions ——— */
  function describeValue(node, v) {
    var text = R.src.slice(node.start, node.end);
    return text.length <= 30 ? text : (v === undefined ? 'undefined' : typeOf(v));
  }
  function evaluate(n, env) {
    switch (n.type) {
      case 'Literal': return n.value;
      case 'Identifier': return lookup(n, env);
      case 'TemplateLiteral':
        var s = '';
        for (var i = 0; i < n.quasis.length; i++) {
          s += n.quasis[i].value.cooked;
          if (i < n.expressions.length) s += toStr(evaluate(n.expressions[i], env));
        }
        return s;
      case 'ArrayExpression':
        var arr = [];
        n.elements.forEach(function (e) {
          if (!e) { arr.push(undefined); return; }
          if (e.type === 'SpreadElement') { var sv = evaluate(e.argument, env); if (sv === null || sv === undefined || typeof sv === 'number' || isObj(sv)) throw typeErr(describeValue(e.argument, sv) + ' is not iterable'); arr.push.apply(arr, iterate(sv)); }
          else arr.push(evaluate(e, env));
        });
        return arr;
      case 'ObjectExpression':
        var o = obj();
        n.properties.forEach(function (p) {
          if (p.type === 'SpreadElement') { var sp = evaluate(p.argument, env); if (isObj(sp)) Object.keys(sp).forEach(function (k) { o[k] = sp[k]; }); else if (Array.isArray(sp)) sp.forEach(function (x, j) { o[j] = x; }); return; }
          var key = p.computed ? propKey(evaluate(p.key, env)) : (p.key.type === 'Identifier' ? p.key.name : propKey(p.key.value));
          var val = evaluate(p.value, env);
          if (val instanceof Fn && !val.name && !val.builtin) val.name = key;
          o[key] = val;
        });
        return o;
      case 'FunctionExpression': case 'ArrowFunctionExpression': return makeFn(n, env);
      case 'UnaryExpression': return unary(n, env);
      case 'UpdateExpression': return update(n, env);
      case 'BinaryExpression': return binary(n.operator, evaluate(n.left, env), evaluate(n.right, env), n);
      case 'LogicalExpression':
        var l = evaluate(n.left, env);
        if (n.operator === '&&') return l ? evaluate(n.right, env) : l;
        if (n.operator === '||') return l ? l : evaluate(n.right, env);
        return l === null || l === undefined ? evaluate(n.right, env) : l;
      case 'AssignmentExpression': return assignment(n, env);
      case 'ConditionalExpression': return evaluate(n.test, env) ? evaluate(n.consequent, env) : evaluate(n.alternate, env);
      case 'SequenceExpression': var last; n.expressions.forEach(function (e) { last = evaluate(e, env); }); return last;
      case 'MemberExpression': return member(n, env, false).value;
      case 'ChainExpression': try { return evaluate(n.expression, env); } catch (e) { if (e === SHORT) return undefined; throw e; }
      case 'CallExpression': return call(n, env);
      case 'NewExpression': return construct(n, env);
      case 'ThisExpression': var th = env.find('%this'); return th ? th.value : undefined;
    }
    throw jsError('Refusé', 'Cette expression n\'est pas connue du jeu (' + n.type + ')', lineOf(n));
  }
  var SHORT = { short: true };
  function lookup(n, env) {
    var b = env.find(n.name);
    if (b) {
      if (!b.init) throw jsError('ReferenceError', 'Cannot access \'' + n.name + '\' before initialization', lineOf(n), { varName: n.name });
      return b.value;
    }
    if (n.name === 'undefined') return undefined;
    if (n.name === 'NaN') return NaN;
    if (n.name === 'Infinity') return Infinity;
    if (own(GLOBALS, n.name)) return GLOBALS[n.name];
    if (n.name === 'document' && R.doc) return R.doc;
    throw jsError('ReferenceError', n.name + ' is not defined', lineOf(n), { varName: n.name });
  }
  function unary(n, env) {
    if (n.operator === 'typeof') {
      if (n.argument.type === 'Identifier' && !env.find(n.argument.name) && !own(GLOBALS, n.argument.name) && !(n.argument.name === 'document' && R.doc)) return 'undefined';
      var t = evaluate(n.argument, env);
      return t instanceof NS ? 'object' : (t instanceof El ? 'object' : typeOf(t));
    }
    if (n.operator === 'delete') {
      if (n.argument.type !== 'MemberExpression') return true;
      var o = evaluate(n.argument.object, env), k = n.argument.computed ? propKey(evaluate(n.argument.property, env)) : n.argument.property.name;
      if (isObj(o) || Array.isArray(o)) delete o[k];
      return true;
    }
    var v = evaluate(n.argument, env);
    switch (n.operator) {
      case '-': return -toNum(v);
      case '+': return toNum(v);
      case '!': return !v;
      case 'void': return undefined;
      case '~': return ~toNum(v);
    }
    throw jsError('Refusé', 'Opérateur inconnu du jeu : ' + n.operator, lineOf(n));
  }
  function binary(op, a, b, n) {
    switch (op) {
      case '+':
        a = toPrim(a); b = toPrim(b);
        if (typeof a === 'string' || typeof b === 'string') return toStr(a) + toStr(b);
        return toNum(a) + toNum(b);
      case '-': return toNum(a) - toNum(b);
      case '*': return toNum(a) * toNum(b);
      case '/': return toNum(a) / toNum(b);
      case '%': return toNum(a) % toNum(b);
      case '**': return Math.pow(toNum(a), toNum(b));
      case '===': return a === b;
      case '!==': return a !== b;
      case '==': return looseEq(a, b);
      case '!=': return !looseEq(a, b);
      case '<': case '>': case '<=': case '>=':
        a = toPrim(a); b = toPrim(b);
        if (typeof a === 'string' && typeof b === 'string') return op === '<' ? a < b : op === '>' ? a > b : op === '<=' ? a <= b : a >= b;
        var x = toNum(a), y = toNum(b);
        return op === '<' ? x < y : op === '>' ? x > y : op === '<=' ? x <= y : x >= y;
      case 'in':
        if (isObj(b)) return own(b, propKey(a));
        if (Array.isArray(b)) { var k = propKey(a); return k === 'length' || (isIndex(k) && Number(k) < b.length); }
        throw typeErr('Cannot use \'in\' operator to search for \'' + toStr(a) + '\' in ' + toStr(b));
      case '&': return toNum(a) & toNum(b);
      case '|': return toNum(a) | toNum(b);
      case '^': return toNum(a) ^ toNum(b);
      case '<<': return toNum(a) << toNum(b);
      case '>>': return toNum(a) >> toNum(b);
      case '>>>': return toNum(a) >>> toNum(b);
      case 'instanceof': throw jsError('Refusé', 'instanceof n\'est pas au programme de ce jeu', n ? lineOf(n) : R.line);
    }
    throw jsError('Refusé', 'Opérateur inconnu du jeu : ' + op, n ? lineOf(n) : R.line);
  }
  function readTarget(t, env) {
    if (t.type === 'Identifier') return lookup(t, env);
    return member(t, env, false).value;
  }
  function update(n, env) {
    var old = toNum(readTarget(n.argument, env)), now = n.operator === '++' ? old + 1 : old - 1;
    assignTo(n.argument, now, env);
    return n.prefix ? now : old;
  }
  function assignment(n, env) {
    if (n.operator === '=') {
      var v = evaluate(n.right, env);
      if (n.left.type === 'Identifier' && v instanceof Fn && !v.name && !v.builtin) v.name = n.left.name;
      return assignTo(n.left, v, env);
    }
    var cur = readTarget(n.left, env);
    if (n.operator === '&&=') return cur ? assignTo(n.left, evaluate(n.right, env), env) : cur;
    if (n.operator === '||=') return cur ? cur : assignTo(n.left, evaluate(n.right, env), env);
    if (n.operator === '??=') return cur === null || cur === undefined ? assignTo(n.left, evaluate(n.right, env), env) : cur;
    return assignTo(n.left, binary(n.operator.slice(0, -1), cur, evaluate(n.right, env), n), env);
  }
  function member(n, env, forCall) {
    var o = evaluate(n.object, env);
    if (n.optional && (o === null || o === undefined)) throw SHORT;
    var k = n.computed ? propKey(evaluate(n.property, env)) : n.property.name;
    R.line = lineOf(n);
    return { object: o, key: k, value: getMember(o, k, n) };
  }
  function call(n, env) {
    var fn, self, calleeText;
    if (n.callee.type === 'MemberExpression') {
      var m = member(n.callee, env, true);
      fn = m.value; self = m.object;
    } else {
      fn = evaluate(n.callee, env);
    }
    if (n.optional && (fn === null || fn === undefined)) throw SHORT;
    var args = [];
    n.arguments.forEach(function (a) {
      if (a.type === 'SpreadElement') { var sv = evaluate(a.argument, env); args.push.apply(args, iterate(sv)); }
      else args.push(evaluate(a, env));
    });
    R.line = lineOf(n);
    if (!(fn instanceof Fn)) {
      calleeText = R.src.slice(n.callee.start, n.callee.end).replace(/\((?:[^()]|\([^()]*\))*\)/g, '(...)');
      throw typeErr(calleeText + ' is not a function');
    }
    return callFn(fn, self, args, lineOf(n));
  }
  function callFn(fn, self, args, line) {
    if (fn.builtin) return fn.builtin.apply(null, [args, self, line]);
    if (++R.depth > 250) { R.depth = 0; throw jsError('RangeError', 'Maximum call stack size exceeded', line); }
    if (++R.steps > R.maxSteps) throw STOP;
    var fenv = new Env(fn.env, true);
    if (!fn.arrow) fenv.declare('%this', 'const', self === undefined ? undefined : self, true);
    fn.params.forEach(function (p, i) {
      if (p.type === 'RestElement') bindPattern(p.argument, args.slice(i), fenv, 'let');
      else bindPattern(p, args[i], fenv, 'let');
    });
    try {
      if (fn.expr) return evaluate(fn.body, fenv);
      var r = execBlock(fn.body.body, new Env(fenv));
      return r instanceof Ret ? r.value : undefined;
    } finally { R.depth--; }
  }
  function construct(n, env) {
    var name = n.callee.type === 'Identifier' ? n.callee.name : R.src.slice(n.callee.start, n.callee.end);
    var args = n.arguments.map(function (a) { return evaluate(a, env); });
    if (/^(Error|TypeError|RangeError)$/.test(name)) { var e = obj(); Object.defineProperty(e, '__error', { value: true }); e.name = name; e.message = args.length ? toStr(args[0]) : ''; return e; }
    if (name === 'Array') {
      if (args.length === 1 && typeof args[0] === 'number') { var a = []; for (var i = 0; i < args[0]; i++) a.push(undefined); return a; }
      return args;
    }
    throw jsError('Refusé', 'new ' + name + ' n\'est pas au programme de ce jeu', lineOf(n));
  }

  /* ——— Properties ——— */
  function getMember(o, k, node) {
    if (o === null || o === undefined) throw typeErr('Cannot read properties of ' + (o === null ? 'null' : 'undefined') + ' (reading \'' + k + '\')');
    if (typeof o === 'string') {
      if (k === 'length') return o.length;
      if (isIndex(k)) return Number(k) < o.length ? o[Number(k)] : undefined;
      if (own(STRING_METHODS, k)) return bound(STRING_METHODS[k], k);
      return undefined;
    }
    if (typeof o === 'number') { if (own(NUMBER_METHODS, k)) return bound(NUMBER_METHODS[k], k); return undefined; }
    if (typeof o === 'boolean') { if (k === 'toString') return bound(function (a, s) { return String(s); }, k); return undefined; }
    if (Array.isArray(o)) {
      if (k === 'length') return o.length;
      if (isIndex(k)) return o[Number(k)];
      if (own(ARRAY_METHODS, k)) return bound(ARRAY_METHODS[k], k);
      if (own(o, k)) return o[k];
      return undefined;
    }
    if (o instanceof Fn) { if (o.statics && own(o.statics, k)) return o.statics[k]; if (k === 'name') return o.name; if (k === 'length') return o.params ? o.params.length : o.arity; return undefined; }
    if (o instanceof NS) { if (o.getter) return o.getter(k); return own(o.members, k) ? o.members[k] : undefined; }
    if (o instanceof El) return elGet(o, k);
    if (isObj(o)) return own(o, k) ? o[k] : undefined;
    return undefined;
  }
  var boundCache = new Map();
  function bound(f, name) { var b = boundCache.get(f); if (!b) { b = builtin(name, f); boundCache.set(f, b); } return b; }
  function setMember(o, k, v, node) {
    if (o === null || o === undefined) throw typeErr('Cannot set properties of ' + (o === null ? 'null' : 'undefined') + ' (setting \'' + k + '\')');
    if (typeof o === 'string' || typeof o === 'number' || typeof o === 'boolean') throw typeErr('Cannot create property \'' + k + '\' on ' + typeof o + ' \'' + toStr(o) + '\'');
    if (Array.isArray(o)) {
      if (k === 'length') { var n = toNum(v); if (n !== n || n < 0 || n !== Math.floor(n)) throw jsError('RangeError', 'Invalid array length'); o.length = n; return; }
      if (isIndex(k)) { var i = Number(k); if (i > 100000) throw jsError('RangeError', 'Ce tableau deviendrait trop grand pour le jeu'); o[i] = v; return; }
      o[k] = v; return;
    }
    if (o instanceof El) return elSet(o, k, v);
    if (o instanceof NS) { if (o.setter) return o.setter(k, v); throw typeErr('Cannot assign to read only property \'' + k + '\' of object \'' + o.name + '\''); }
    if (o instanceof Fn) return;
    if (isObj(o)) { o[k] = v; return; }
  }

  /* ——— Built-ins ——— */
  function fnArg(f) {
    if (f instanceof Fn) return f;
    var d = f === undefined || f === null ? String(f) : (typeof f === 'number' ? 'number ' + numStr(f) : (typeof f === 'string' ? 'string "' + f + '"' : (typeof f === 'boolean' ? 'boolean ' + f : (Array.isArray(f) ? '[object Array]' : '#<Object>'))));
    throw typeErr(d + ' is not a function');
  }
  function cb(f, args) { return callFn(f, undefined, args, R.line); }
  function cmpDefault(x, y) {
    if (x === undefined && y === undefined) return 0;
    if (x === undefined) return 1;
    if (y === undefined) return -1;
    var a = toStr(x), b = toStr(y);
    return a < b ? -1 : a > b ? 1 : 0;
  }
  function stableSort(arr, cmp) {
    return arr.map(function (v, i) { return [v, i]; }).sort(function (p, q) { var c = cmp(p[0], q[0]); return c || p[1] - q[1]; }).map(function (p) { return p[0]; });
  }
  function relIndex(i, len, def) { if (i === undefined) return def; i = Math.trunc(toNum(i)) || 0; return i < 0 ? Math.max(len + i, 0) : Math.min(i, len); }
  var ARRAY_METHODS = {
    push: function (a, s) { a.forEach(function (x) { s.push(x); }); return s.length; },
    pop: function (a, s) { return s.pop(); },
    shift: function (a, s) { return s.shift(); },
    unshift: function (a, s) { s.unshift.apply(s, a); return s.length; },
    includes: function (a, s) { var v = a[0]; return s.some(function (x) { return x === v || (x !== x && v !== v); }); },
    indexOf: function (a, s) { return s.indexOf(a[0], a[1] === undefined ? 0 : toNum(a[1])); },
    lastIndexOf: function (a, s) { return s.lastIndexOf(a[0]); },
    join: function (a, s) { var sep = a[0] === undefined ? ',' : toStr(a[0]); return s.map(function (x) { return x === null || x === undefined ? '' : toStr(x); }).join(sep); },
    slice: function (a, s) { var st = relIndex(a[0], s.length, 0), en = relIndex(a[1], s.length, s.length); return s.slice(st, en); },
    splice: function (a, s) { var st = relIndex(a[0], s.length, 0), cnt = a.length < 2 ? s.length - st : Math.max(0, Math.min(Math.trunc(toNum(a[1])) || 0, s.length - st)); return Array.prototype.splice.apply(s, [st, cnt].concat(a.slice(2))); },
    concat: function (a, s) { var out = s.slice(); a.forEach(function (x) { if (Array.isArray(x)) out.push.apply(out, x); else out.push(x); }); return out; },
    reverse: function (a, s) { return s.reverse(); },
    sort: function (a, s) {
      var f = a[0], cmp = f === undefined ? cmpDefault : function (x, y) { if (x === undefined) return y === undefined ? 0 : 1; if (y === undefined) return -1; var r = toNum(cb(fnArg(f), [x, y])); return r !== r ? 0 : r; };
      var sorted = stableSort(s, cmp);
      for (var i = 0; i < sorted.length; i++) s[i] = sorted[i];
      return s;
    },
    map: function (a, s) { var f = fnArg(a[0]), out = []; for (var i = 0; i < s.length; i++) out.push(cb(f, [s[i], i, s])); return out; },
    filter: function (a, s) { var f = fnArg(a[0]), out = []; for (var i = 0; i < s.length; i++) if (cb(f, [s[i], i, s])) out.push(s[i]); return out; },
    forEach: function (a, s) { var f = fnArg(a[0]); for (var i = 0; i < s.length; i++) cb(f, [s[i], i, s]); return undefined; },
    find: function (a, s) { var f = fnArg(a[0]); for (var i = 0; i < s.length; i++) if (cb(f, [s[i], i, s])) return s[i]; return undefined; },
    findIndex: function (a, s) { var f = fnArg(a[0]); for (var i = 0; i < s.length; i++) if (cb(f, [s[i], i, s])) return i; return -1; },
    some: function (a, s) { var f = fnArg(a[0]); for (var i = 0; i < s.length; i++) if (cb(f, [s[i], i, s])) return true; return false; },
    every: function (a, s) { var f = fnArg(a[0]); for (var i = 0; i < s.length; i++) if (!cb(f, [s[i], i, s])) return false; return true; },
    reduce: function (a, s) {
      var f = fnArg(a[0]), i = 0, acc;
      if (a.length > 1) acc = a[1];
      else { if (!s.length) throw typeErr('Reduce of empty array with no initial value'); acc = s[0]; i = 1; }
      for (; i < s.length; i++) acc = cb(f, [acc, s[i], i, s]);
      return acc;
    },
    at: function (a, s) { var i = Math.trunc(toNum(a[0])) || 0; if (i < 0) i += s.length; return s[i]; },
    fill: function (a, s) { for (var i = relIndex(a[1], s.length, 0); i < relIndex(a[2], s.length, s.length); i++) s[i] = a[0]; return s; },
    flat: function (a, s) { var out = []; s.forEach(function (x) { if (Array.isArray(x)) out.push.apply(out, x); else out.push(x); }); return out; },
    toString: function (a, s) { return toStr(s); }
  };
  var STRING_METHODS = {
    toUpperCase: function (a, s) { return s.toUpperCase(); },
    toLowerCase: function (a, s) { return s.toLowerCase(); },
    trim: function (a, s) { return s.trim(); },
    trimStart: function (a, s) { return s.trimStart(); },
    trimEnd: function (a, s) { return s.trimEnd(); },
    includes: function (a, s) { return s.includes(toStr(a[0]), a[1] === undefined ? 0 : toNum(a[1])); },
    startsWith: function (a, s) { return s.startsWith(toStr(a[0])); },
    endsWith: function (a, s) { return s.endsWith(toStr(a[0])); },
    indexOf: function (a, s) { return s.indexOf(toStr(a[0]), a[1] === undefined ? 0 : toNum(a[1])); },
    lastIndexOf: function (a, s) { return s.lastIndexOf(toStr(a[0])); },
    slice: function (a, s) { return s.slice(a[0] === undefined ? 0 : toNum(a[0]), a[1] === undefined ? undefined : toNum(a[1])); },
    substring: function (a, s) { return s.substring(a[0] === undefined ? 0 : toNum(a[0]), a[1] === undefined ? undefined : toNum(a[1])); },
    split: function (a, s) { return a[0] === undefined ? [s] : s.split(toStr(a[0])); },
    replace: function (a, s) { if (a[1] instanceof Fn) throw jsError('Refusé', 'replace avec une fonction n\'est pas au programme de ce jeu'); return s.replace(toStr(a[0]), function () { return toStr(a[1]); }); },
    replaceAll: function (a, s) { return s.split(toStr(a[0])).join(toStr(a[1])); },
    repeat: function (a, s) { var n = toNum(a[0]); if (n < 0 || n === Infinity) throw jsError('RangeError', 'Invalid count value: ' + numStr(n)); if (s.length * n > 100000) throw jsError('RangeError', 'Ce texte deviendrait trop long pour le jeu'); return s.repeat(n); },
    padStart: function (a, s) { return s.padStart(toNum(a[0]), a[1] === undefined ? ' ' : toStr(a[1])); },
    padEnd: function (a, s) { return s.padEnd(toNum(a[0]), a[1] === undefined ? ' ' : toStr(a[1])); },
    charAt: function (a, s) { return s.charAt(a[0] === undefined ? 0 : toNum(a[0])); },
    at: function (a, s) { return s.at(toNum(a[0])); },
    concat: function (a, s) { return s + a.map(toStr).join(''); },
    toString: function (a, s) { return s; }
  };
  var NUMBER_METHODS = {
    toFixed: function (a, s) { var d = a[0] === undefined ? 0 : toNum(a[0]); if (d < 0 || d > 100) throw jsError('RangeError', 'toFixed() digits argument must be between 0 and 100'); return s.toFixed(d); },
    toString: function (a, s) { return a[0] === undefined ? String(s) : s.toString(toNum(a[0])); }
  };
  function num1(f) { return function (a) { return f(toNum(a[0])); }; }
  var GLOBALS = {
    console: new NS('console', {
      log: builtin('log', function (a) { print(format(a)); return undefined; }),
      info: builtin('info', function (a) { print(format(a)); return undefined; }),
      error: builtin('error', function (a) { print(format(a)); return undefined; }),
      warn: builtin('warn', function (a) { print(format(a)); return undefined; })
    }),
    Math: new NS('Math', {
      PI: Math.PI, E: Math.E,
      round: builtin('round', num1(Math.round)), floor: builtin('floor', num1(Math.floor)), ceil: builtin('ceil', num1(Math.ceil)),
      trunc: builtin('trunc', num1(Math.trunc)), abs: builtin('abs', num1(Math.abs)), sqrt: builtin('sqrt', num1(Math.sqrt)),
      sign: builtin('sign', num1(Math.sign)),
      pow: builtin('pow', function (a) { return Math.pow(toNum(a[0]), toNum(a[1])); }),
      max: builtin('max', function (a) { return Math.max.apply(null, a.map(toNum)); }),
      min: builtin('min', function (a) { return Math.min.apply(null, a.map(toNum)); }),
      random: builtin('random', function () { throw jsError('Refusé', 'Math.random n\'est pas permis ici : un programme vérifié doit toujours afficher la même chose'); })
    }),
    JSON: new NS('JSON', {
      stringify: builtin('stringify', function (a) { var ind = typeof a[2] === 'number' ? new Array(Math.min(10, a[2]) + 1).join(' ') : (typeof a[2] === 'string' ? a[2].slice(0, 10) : ''); return jsonStr(a[0], ind); })
    }),
    Object: new NS('Object', {
      keys: builtin('keys', function (a) { return keysOf(a[0]); }),
      values: builtin('values', function (a) { var o = a[0]; return keysOf(o).map(function (k) { return getMember(o, k); }); }),
      entries: builtin('entries', function (a) { var o = a[0]; return keysOf(o).map(function (k) { return [k, getMember(o, k)]; }); })
    }),
    Array: new NS('Array', {
      isArray: builtin('isArray', function (a) { return Array.isArray(a[0]); }),
      from: builtin('from', function (a) { var src = a[0]; if (typeof src === 'string' || Array.isArray(src)) { var out = iterate(src); return a[1] instanceof Fn ? out.map(function (x, i) { return cb(a[1], [x, i]); }) : out; } if (isObj(src) && typeof src.length === 'number') { var r = []; for (var i = 0; i < src.length; i++) r.push(a[1] instanceof Fn ? cb(a[1], [undefined, i]) : undefined); return r; } return []; })
    }),
    Number: builtin('Number', function (a) { return a.length ? toNum(a[0]) : 0; }),
    String: builtin('String', function (a) { return a.length ? toStr(a[0]) : ''; }),
    Boolean: builtin('Boolean', function (a) { return !!a[0]; }),
    parseInt: builtin('parseInt', function (a) { return parseInt(toStr(a[0]), a[1] === undefined ? undefined : toNum(a[1])); }),
    parseFloat: builtin('parseFloat', function (a) { return parseFloat(toStr(a[0])); }),
    isNaN: builtin('isNaN', function (a) { return isNaN(toNum(a[0])); })
  };
  // Number.isInteger and friends: a function that also carries members.
  GLOBALS.Number.statics = { isInteger: builtin('isInteger', function (a) { return Number.isInteger(a[0]); }), isNaN: builtin('isNaN', function (a) { return Number.isNaN(a[0]); }), parseInt: GLOBALS.parseInt, parseFloat: GLOBALS.parseFloat, MAX_SAFE_INTEGER: Number.MAX_SAFE_INTEGER };
  function keysOf(o) {
    if (o === null || o === undefined) throw typeErr('Cannot convert undefined or null to object');
    if (Array.isArray(o) || typeof o === 'string') return Object.keys(o);
    if (isObj(o)) return Object.keys(o);
    return [];
  }
  function print(text) {
    R.outLen += text.length + 1;
    if (R.outLen > 200000) { R.out.push(text.slice(0, 1000) + '\n'); throw jsError('Arrêt', 'Le programme affiche trop de choses (plus de 200 000 caractères)', R.line, { flood: true }); }
    R.out.push(text + '\n');
  }

  /* ——— The page (chapter 8): a small DOM ——— */
  var VOID = { input: 1, br: 1, img: 1, hr: 1 };
  var ALLOWED = { p: 1, span: 1, div: 1, ul: 1, ol: 1, li: 1, b: 1, strong: 1, em: 1, i: 1, h1: 1, h2: 1, h3: 1, h4: 1, button: 1, input: 1, label: 1, table: 1, thead: 1, tbody: 1, tr: 1, td: 1, th: 1, br: 1, section: 1, header: 1, footer: 1, main: 1, small: 1, form: 1, select: 1, option: 1, textarea: 1, body: 1 };
  var ATTRS = { type: 1, placeholder: 1, for: 1, name: 1, min: 1, max: 1, step: 1, title: 1, 'aria-label': 1, colspan: 1, rowspan: 1 };
  function El(tag) { this.tag = tag; this.id = ''; this.classes = []; this.attrs = {}; this.style = {}; this.children = []; this.parent = null; this.listeners = {}; this.value = ''; this.checked = false; this.disabled = false; this.hidden = false; this.data = {}; }
  function Text(t) { this.text = t; }
  function elKind(e) { return { button: 'Button', input: 'Input', p: 'Paragraph', div: 'Div', span: 'Span', ul: 'UList', ol: 'OList', li: 'LI', h1: 'Heading', h2: 'Heading', h3: 'Heading', table: 'Table' }[e.tag] || ''; }
  function decode(s) { return String(s).replace(/&(amp|lt|gt|quot|#39|nbsp);/g, function (m, e) { return { amp: '&', lt: '<', gt: '>', quot: '"', '#39': "'", nbsp: ' ' }[e]; }); }
  function escText(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
  function escAttr(s) { return escText(s).replace(/"/g, '&quot;'); }
  function parseHtml(html, parent) {
    var re = /<!--[\s\S]*?-->|<\/?([a-zA-Z][a-zA-Z0-9]*)([^>]*)>|([^<]+)|</g, m, stack = [parent];
    while ((m = re.exec(html))) {
      var top = stack[stack.length - 1];
      if (m[0].slice(0, 4) === '<!--') continue;
      if (m[3] !== undefined || m[0] === '<') { appendChild(top, new Text(decode(m[3] !== undefined ? m[3] : '<'))); continue; }
      var tag = m[1].toLowerCase(), closing = m[0].charAt(1) === '/';
      if (closing) {
        for (var i = stack.length - 1; i > 0; i--) if (stack[i].tag === tag) { stack.length = i; break; }
        continue;
      }
      if (!ALLOWED[tag]) continue;
      var e = new El(tag), ar = /([a-zA-Z][\w-]*)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>"']+)))?/g, a;
      while ((a = ar.exec(m[2]))) {
        var name = a[1].toLowerCase(), val = decode(a[2] !== undefined ? a[2] : (a[3] !== undefined ? a[3] : (a[4] !== undefined ? a[4] : '')));
        if (name === 'id') e.id = val;
        else if (name === 'class') e.classes = val.split(/\s+/).filter(Boolean);
        else if (name === 'value') e.value = val;
        else if (name === 'checked') e.checked = true;
        else if (name === 'disabled') e.disabled = true;
        else if (name === 'hidden') e.hidden = true;
        else if (name.indexOf('data-') === 0) e.data[camel(name.slice(5))] = val;
        else if (ATTRS[name]) e.attrs[name] = val;
      }
      if (tag === 'textarea') { var close = html.indexOf('</textarea>', re.lastIndex); var inner = close === -1 ? html.slice(re.lastIndex) : html.slice(re.lastIndex, close); e.value = decode(inner); re.lastIndex = close === -1 ? html.length : close + 11; appendChild(top, e); continue; }
      appendChild(top, e);
      if (!VOID[tag] && !/\/\s*$/.test(m[2])) stack.push(e);
    }
  }
  function camel(s) { return s.replace(/-([a-z])/g, function (m, c) { return c.toUpperCase(); }); }
  function kebab(s) { return s.replace(/[A-Z]/g, function (c) { return '-' + c.toLowerCase(); }); }
  function appendChild(p, c) { if (c instanceof El) { if (c.parent) removeChild(c.parent, c); c.parent = p; } p.children.push(c); return c; }
  function removeChild(p, c) { var i = p.children.indexOf(c); if (i !== -1) p.children.splice(i, 1); c.parent = null; }
  function textOf(e) { return e instanceof Text ? e.text : e.children.map(textOf).join(''); }
  function styleText(e) { return Object.keys(e.style).filter(function (k) { return e.style[k] !== ''; }).map(function (k) { return kebab(k) + ': ' + e.style[k]; }).join('; '); }
  function elOpenTag(e) {
    var s = '<' + e.tag;
    if (e.id) s += ' id="' + escAttr(e.id) + '"';
    if (e.classes.length) s += ' class="' + escAttr(e.classes.join(' ')) + '"';
    Object.keys(e.attrs).forEach(function (k) { s += ' ' + k + '="' + escAttr(e.attrs[k]) + '"'; });
    Object.keys(e.data).forEach(function (k) { s += ' data-' + kebab(k) + '="' + escAttr(e.data[k]) + '"'; });
    if ((e.tag === 'input' || e.tag === 'option') && e.value !== '') s += ' value="' + escAttr(e.value) + '"';
    if (e.checked) s += ' checked';
    if (e.disabled) s += ' disabled';
    if (e.hidden) s += ' hidden';
    var st = styleText(e);
    if (st) s += ' style="' + escAttr(st) + '"';
    return s + '>';
  }
  function serialize(e) {
    if (e instanceof Text) return escText(e.text);
    if (e.tag === 'textarea') return elOpenTag(e) + escText(e.value) + '</textarea>';
    return elOpenTag(e) + (VOID[e.tag] ? '' : e.children.map(serialize).join('') + '</' + e.tag + '>');
  }
  function innerHtml(e) { return e.children.map(serialize).join(''); }
  /* Selectors: tag, #id, .class and their combinations, separated by spaces (a descendant) or > (a child). */
  function parseSelector(sel) {
    sel = String(sel).trim();
    var groups = sel.split(/\s*,\s*/);
    return groups.map(function (g) {
      var parts = [], tokens = g.replace(/\s*>\s*/g, ' > ').split(/\s+/), rel = ' ';
      tokens.forEach(function (t) {
        if (t === '>') { rel = '>'; return; }
        var m = /^([a-zA-Z][a-zA-Z0-9]*|\*)?((?:[#.][\w-]+)*)$/.exec(t);
        if (!m) throw jsError('SyntaxError', 'Failed to execute \'querySelector\' on \'Document\': \'' + sel + '\' is not a valid selector.');
        var c = { tag: m[1] && m[1] !== '*' ? m[1].toLowerCase() : null, id: null, classes: [], rel: rel };
        (m[2].match(/[#.][\w-]+/g) || []).forEach(function (x) { if (x[0] === '#') c.id = x.slice(1); else c.classes.push(x.slice(1)); });
        parts.push(c); rel = ' ';
      });
      return parts;
    });
  }
  function matchesOne(e, c) { return (!c.tag || e.tag === c.tag) && (!c.id || e.id === c.id) && c.classes.every(function (x) { return e.classes.indexOf(x) !== -1; }); }
  function matches(e, parts, i) {
    if (!matchesOne(e, parts[i])) return false;
    if (i === 0) return true;
    if (parts[i].rel === '>') return !!e.parent && e.parent.tag !== '#root' && matches(e.parent, parts, i - 1);
    for (var p = e.parent; p && p.tag !== '#root'; p = p.parent) if (matches(p, parts, i - 1)) return true;
    return false;
  }
  function selectAll(rootEl, sel) {
    var groups = parseSelector(sel), out = [];
    (function walk(e) {
      e.children.forEach(function (c) {
        if (!(c instanceof El)) return;
        if (groups.some(function (g) { return matches(c, g, g.length - 1); })) out.push(c);
        walk(c);
      });
    })(rootEl);
    return out;
  }
  function nodeList(list) { var a = list.slice(); Object.defineProperty(a, '__nodeList', { value: true }); return a; }
  function classList(e) {
    return new NS('DOMTokenList', {
      add: builtin('add', function (a) { a.forEach(function (c) { c = toStr(c); if (e.classes.indexOf(c) === -1) e.classes.push(c); }); }),
      remove: builtin('remove', function (a) { a.forEach(function (c) { c = toStr(c); var i = e.classes.indexOf(c); if (i !== -1) e.classes.splice(i, 1); }); }),
      toggle: builtin('toggle', function (a) { var c = toStr(a[0]), i = e.classes.indexOf(c), force = a.length > 1 ? !!a[1] : i === -1; if (force && i === -1) e.classes.push(c); if (!force && i !== -1) e.classes.splice(i, 1); return force; }),
      contains: builtin('contains', function (a) { return e.classes.indexOf(toStr(a[0])) !== -1; }),
      length: e.classes.length
    });
  }
  function styleOf(e) {
    var ns = new NS('CSSStyleDeclaration', {});
    ns.getter = function (k) { return own(e.style, k) ? e.style[k] : ''; };
    ns.setter = function (k, v) { if (!/^[a-zA-Z]+$/.test(k)) return; var s = toStr(v); if (/[<>"{};]|url\(|expression/i.test(s)) return; e.style[k] = s; };
    return ns;
  }
  function elMethods(e) {
    return {
      addEventListener: function (a) { var t = toStr(a[0]); fnArg(a[1]); (e.listeners[t] = e.listeners[t] || []).push(a[1]); },
      removeEventListener: function (a) { var t = toStr(a[0]), l = e.listeners[t] || [], i = l.indexOf(a[1]); if (i !== -1) l.splice(i, 1); },
      appendChild: function (a) { if (!(a[0] instanceof El)) throw typeErr('Failed to execute \'appendChild\' on \'Node\': parameter 1 is not of type \'Node\'.'); return appendChild(e, a[0]); },
      append: function (a) { a.forEach(function (x) { appendChild(e, x instanceof El ? x : new Text(toStr(x))); }); },
      prepend: function (a) { a.slice().reverse().forEach(function (x) { var c = x instanceof El ? x : new Text(toStr(x)); if (c instanceof El && c.parent) removeChild(c.parent, c); if (c instanceof El) c.parent = e; e.children.unshift(c); }); },
      remove: function () { if (e.parent) removeChild(e.parent, e); },
      setAttribute: function (a) { elSetAttr(e, toStr(a[0]).toLowerCase(), toStr(a[1])); },
      getAttribute: function (a) { return elGetAttr(e, toStr(a[0]).toLowerCase()); },
      removeAttribute: function (a) { var n = toStr(a[0]).toLowerCase(); if (n === 'id') e.id = ''; else if (n === 'class') e.classes = []; else if (n === 'disabled') e.disabled = false; else if (n === 'hidden') e.hidden = false; else delete e.attrs[n]; },
      hasAttribute: function (a) { return elGetAttr(e, toStr(a[0]).toLowerCase()) !== null; },
      querySelector: function (a) { return selectAll(e, toStr(a[0]))[0] || null; },
      querySelectorAll: function (a) { return nodeList(selectAll(e, toStr(a[0]))); },
      click: function () { dispatch(e, 'click'); },
      closest: function (a) { var g = parseSelector(toStr(a[0])); for (var p = e; p && p.tag !== '#root'; p = p.parent) if (g.some(function (x) { return matches(p, x, x.length - 1); })) return p; return null; }
    };
  }
  function elSetAttr(e, n, v) {
    if (n === 'id') e.id = v; else if (n === 'class') e.classes = v.split(/\s+/).filter(Boolean); else if (n === 'value') e.value = v;
    else if (n === 'disabled') e.disabled = true; else if (n === 'hidden') e.hidden = true; else if (n === 'checked') e.checked = true;
    else if (n.indexOf('data-') === 0) e.data[camel(n.slice(5))] = v;
    else if (ATTRS[n]) e.attrs[n] = v;
  }
  function elGetAttr(e, n) {
    if (n === 'id') return e.id || null; if (n === 'class') return e.classes.length ? e.classes.join(' ') : null; if (n === 'value') return e.value;
    if (n === 'disabled') return e.disabled ? '' : null; if (n === 'hidden') return e.hidden ? '' : null;
    if (n.indexOf('data-') === 0) { var k = camel(n.slice(5)); return own(e.data, k) ? e.data[k] : null; }
    return own(e.attrs, n) ? e.attrs[n] : null;
  }
  function elGet(e, k) {
    switch (k) {
      case 'id': return e.id;
      case 'className': return e.classes.join(' ');
      case 'tagName': case 'nodeName': return e.tag.toUpperCase();
      case 'textContent': case 'innerText': return textOf(e);
      case 'innerHTML': return innerHtml(e);
      case 'value': return e.value;
      case 'checked': return e.checked;
      case 'disabled': return e.disabled;
      case 'hidden': return e.hidden;
      case 'children': return nodeList(e.children.filter(function (c) { return c instanceof El; }));
      case 'parentElement': case 'parentNode': return e.parent && e.parent.tag !== '#root' ? e.parent : null;
      case 'firstElementChild': return e.children.filter(function (c) { return c instanceof El; })[0] || null;
      case 'lastElementChild': var els = e.children.filter(function (c) { return c instanceof El; }); return els[els.length - 1] || null;
      case 'childElementCount': return e.children.filter(function (c) { return c instanceof El; }).length;
      case 'classList': return classList(e);
      case 'style': return styleOf(e);
      case 'dataset': var ds = new NS('DOMStringMap', e.data); ds.getter = function (key) { return own(e.data, key) ? e.data[key] : undefined; }; ds.setter = function (key, v) { e.data[key] = toStr(v); }; return ds;
    }
    var m = elMethods(e);
    if (own(m, k)) return builtin(k, m[k]);
    return undefined;
  }
  function elSet(e, k, v) {
    switch (k) {
      case 'id': e.id = toStr(v); return;
      case 'className': e.classes = toStr(v).split(/\s+/).filter(Boolean); return;
      case 'textContent': case 'innerText': e.children.forEach(function (c) { if (c instanceof El) c.parent = null; }); e.children = []; var t = toStr(v); if (t !== '') e.children.push(new Text(t)); return;
      case 'innerHTML': e.children.forEach(function (c) { if (c instanceof El) c.parent = null; }); e.children = []; parseHtml(toStr(v), e); return;
      case 'value': e.value = toStr(v); return;
      case 'checked': e.checked = !!v; return;
      case 'disabled': e.disabled = !!v; return;
      case 'hidden': e.hidden = !!v; return;
    }
  }
  function makeDocument(html) {
    var rootEl = new El('#root'), body = new El('body');
    appendChild(rootEl, body);
    parseHtml(String(html || ''), body);
    var doc = new NS('Document', {
      querySelector: builtin('querySelector', function (a) { return selectAll(rootEl, toStr(a[0]))[0] || null; }),
      querySelectorAll: builtin('querySelectorAll', function (a) { return nodeList(selectAll(rootEl, toStr(a[0]))); }),
      getElementById: builtin('getElementById', function (a) { var id = toStr(a[0]); return selectAll(rootEl, '*').filter(function (e) { return e.id === id; })[0] || null; }),
      createElement: builtin('createElement', function (a) { var tag = toStr(a[0]).toLowerCase(); if (!ALLOWED[tag]) throw jsError('Refusé', 'createElement("' + tag + '") n\'est pas au programme de ce jeu'); return new El(tag); }),
      body: body
    });
    doc.body = body;
    return doc;
  }
  function dispatch(target, type) {
    var ev = obj();
    ev.type = type; ev.target = target; ev.currentTarget = target;
    ev.preventDefault = builtin('preventDefault', function () { return undefined; });
    for (var e = target; e && e.tag !== '#root'; e = e.parent) {
      (e.listeners[type] || []).slice().forEach(function (f) { ev.currentTarget = e; callFn(f, e, [ev], R.line); });
    }
  }

  /* ——— Running a program ——— */
  /* Is the text before `pos` inside the parentheses of a call? (V8's « missing ) after argument list ».) */
  function openCall(code, pos) {
    var stack = [], i = 0;
    while (i < pos) {
      var c = code[i];
      if (c === '"' || c === "'" || c === '`') { var q = c; i++; while (i < pos && code[i] !== q) { if (code[i] === '\\') i++; i++; } i++; continue; }
      if (c === '/' && code[i + 1] === '/') { while (i < pos && code[i] !== '\n') i++; continue; }
      if (c === '(' || c === '[' || c === '{') stack.push({ c: c, call: c === '(' && /[\w$)\]]\s*$/.test(code.slice(0, i)) });
      else if (c === ')' || c === ']' || c === '}') stack.pop();
      i++;
    }
    var top = stack[stack.length - 1];
    return !!top && top.c === '(' && top.call;
  }
  function syntaxError(e, code) {
    var msg = String(e.message || '').replace(/\s*\(\d+:\d+\)\s*$/, ''), line = e.loc ? e.loc.line : 1, pos = typeof e.pos === 'number' ? e.pos : 0;
    if (msg === 'Unexpected token') {
      var rest = code.slice(pos).replace(/^\s+/, '');
      if (!rest) msg = 'Unexpected end of input';
      else { var t = /^([A-Za-z_$][\w$]*|\d+(?:\.\d+)?|===|!==|==|!=|<=|>=|=>|&&|\|\||\+\+|--|[^\s])/.exec(rest); msg = /^[A-Za-z_$]/.test(t[1]) ? (KEYWORDS.test(t[1]) ? 'Unexpected token \'' + t[1] + '\'' : 'Unexpected identifier \'' + t[1] + '\'') : (/^\d/.test(t[1]) ? 'Unexpected number' : (/^["']/.test(t[1]) ? 'Unexpected string' : 'Unexpected token \'' + t[1] + '\'')); }
      if ((/^(Unexpected end of input|Unexpected number|Unexpected string|Unexpected identifier)/.test(msg) || (/^Unexpected token '[^)]/.test(msg) && !/^Unexpected token '[a-z]+'$/.test(msg))) && openCall(code, pos)) msg = 'missing ) after argument list';
      else if (msg === 'Unexpected token \';\'' && /\bconst\s+[A-Za-z_$][\w$]*\s*$/.test(code.slice(0, pos))) msg = 'Missing initializer in const declaration';
    } else if (/^Unterminated string constant/.test(msg)) msg = 'Invalid or unexpected token';
    else if (/^Unterminated template/.test(msg)) msg = 'Unterminated template literal';
    else if (/^Unexpected character/.test(msg)) msg = 'Invalid or unexpected token';
    else if (/^Assigning to rvalue/.test(msg)) msg = 'Invalid left-hand side in assignment';
    else if (/^Unexpected keyword '(\w+)'/.test(msg)) msg = 'Unexpected token \'' + /^Unexpected keyword '(\w+)'/.exec(msg)[1] + '\'';
    else if (/^The keyword '(\w+)' is reserved/.test(msg)) msg = 'Unexpected reserved word';
    return { name: 'SyntaxError', message: msg, line: line };
  }
  function run(opts) {
    opts = opts || {};
    var code = String(opts.code || '');
    R = { src: code, out: [], outLen: 0, steps: 0, maxSteps: opts.maxSteps || 60000, trace: opts.trace ? [] : null, depth: 0, line: 1, doc: opts.page !== undefined && opts.page !== null ? makeDocument(opts.page) : null };
    var errors = [], fatal = false, ast = null;
    try {
      ast = root.acorn.parse(code, { ecmaVersion: 2022, sourceType: 'script', locations: true, allowHashBang: false });
    } catch (e) {
      if (!(e instanceof SyntaxError) && !e.loc) throw e;
      errors.push(translate(syntaxError(e, code), 'error'));
      return done(errors, true);
    }
    var pre = precheck(ast);
    if (pre.error) { errors.push(translate(pre.error, 'error')); return done(errors, true); }
    if (pre.warning) errors.push(translate(pre.warning, 'warning'));
    var genv = new Env(null, true);
    try {
      execBlock(ast.body, genv);
      (opts.events || []).forEach(function (ev) {
        if (!R.doc) return;
        var target = selectAll(R.doc.body.parent, ev.target)[0];
        if (!target) throw jsError('Arrêt', 'La page n\'a plus d\'élément ' + ev.target + ' à ' + (ev.type === 'click' ? 'cliquer' : 'remplir'), R.line, { event: true });
        if (ev.value !== undefined) target.value = String(ev.value);
        if (ev.checked !== undefined) target.checked = !!ev.checked;
        R.line = 0;
        dispatch(target, ev.type);
      });
      // What a prediction asks for, read once the events are over (`tail`, never the student's code).
      if (opts.tail) execBlock(root.acorn.parse(String(opts.tail), { ecmaVersion: 2022, sourceType: 'script', locations: true }).body, genv);
    } catch (e) {
      fatal = true;
      if (e === STOP) errors.push(translate({ name: 'Arrêt', message: 'Le programme a dépassé ' + R.maxSteps + ' étapes', line: R.line, stop: true }, 'error'));
      else if (e === SHORT) fatal = false;
      else if (e instanceof Thrown) errors.push(translate(e.err, 'error'));
      else if (e instanceof RangeError) errors.push(translate({ name: 'RangeError', message: 'Maximum call stack size exceeded', line: R.line }, 'error'));
      else errors.push(translate({ name: 'Erreur', message: 'Le jeu n\'a pas su exécuter ce programme (' + (e && e.message) + ')', line: R.line }, 'error'));
    }
    return done(errors, fatal);
  }
  function done(errors, fatal) {
    var out = R.out.join('');
    return { output: R.doc ? serializePage() : out, console: out, errors: errors, fatal: fatal, trace: R.trace || [], steps: R.steps, page: R.doc ? serializePage() : null };
  }
  function serializePage() { return innerHtml(R.doc.body); }

  /* ——— The errors, explained in French ——— */
  function translate(e, level) {
    var m = e.message, fr = e.fr || '', mm;
    if (!fr) {
      if ((mm = /^(\S+) is not defined$/.exec(m))) fr = mm[1] + ' n\'existe pas à cet endroit : elle n\'a pas été déclarée avec let ou const, son nom est mal écrit (une majuscule compte), ou elle a été déclarée dans un autre bloc, entre d\'autres accolades.';
      else if ((mm = /^Cannot access '(\S+)' before initialization$/.exec(m))) fr = mm[1] + ' est utilisée avant la ligne qui la déclare : déplace sa déclaration plus haut.';
      else if (/^Assignment to constant variable/.test(m)) fr = 'Une variable déclarée avec const ne peut plus changer de valeur. Si elle doit changer, déclare-la avec let.';
      else if ((mm = /^Cannot read properties of undefined \(reading '(.*)'\)$/.exec(m))) fr = 'Tu lis « ' + mm[1] + ' » sur quelque chose qui vaut undefined : une case qui n\'existe pas (un indice trop grand ?), une clé mal écrite, ou une fonction qui ne renvoie rien.';
      else if ((mm = /^Cannot read properties of null \(reading '(.*)'\)$/.exec(m))) fr = 'Tu lis « ' + mm[1] + ' » sur null : souvent un querySelector qui n\'a rien trouvé. Vérifie le sélecteur : # devant un id, . devant une classe.';
      else if ((mm = /^Cannot set properties of (undefined|null)/.exec(m))) fr = 'Tu modifies une propriété de quelque chose qui vaut ' + mm[1] + (mm[1] === 'null' ? ' : souvent un querySelector qui n\'a rien trouvé.' : ' : une case ou une clé qui n\'existe pas.');
      else if ((mm = /^(.+) is not a function$/.exec(m))) fr = mm[1] + ' n\'est pas une fonction : son nom est-il bien écrit (majuscules comprises) ? Une propriété comme length s\'écrit sans parenthèses.';
      else if ((mm = /^(.+) is not iterable$/.exec(m))) fr = 'for … of parcourt un tableau ou un texte. ' + mm[1] + ' n\'en est pas un : pour les clés d\'un objet, utilise Object.keys(…) ou for … in.';
      else if (/^Maximum call stack/.test(m)) fr = 'Une fonction s\'appelle elle-même sans jamais s\'arrêter.';
      else if (e.flood) fr = 'Ton programme affiche sans fin : une boucle qui ne s\'arrête jamais ?';
      else if (e.stop) fr = 'Ton programme ne s\'arrête pas : une boucle dont la condition reste toujours vraie ? Vérifie que la variable de la condition change à chaque tour.';
      else if (/^Unexpected end of input/.test(m)) fr = 'Le programme s\'arrête avant d\'être fini : il manque sans doute une accolade } ou une parenthèse ).';
      else if (/^missing \) after argument list/.test(m)) fr = 'Il manque une parenthèse fermante, ou une virgule entre deux valeurs.';
      else if (/^Unexpected token '\)'/.test(m)) fr = 'Une parenthèse fermante de trop, ou une valeur manque avant elle.';
      else if (/^Unexpected token '\}'/.test(m)) fr = 'Une accolade fermante de trop, ou quelque chose manque juste avant elle.';
      else if (/^Unexpected token 'else'/.test(m)) fr = 'Ce else ne suit pas le bloc d\'un if : une accolade mal placée, ou un point-virgule après le if ( ) ?';
      else if (/^Unexpected (identifier|number|string|token)/.test(m)) fr = 'JavaScript ne s\'attendait pas à ça ici : une virgule, un opérateur ou un point manque-t-il ? Regarde la fin de la ligne d\'avant aussi.';
      else if (/^Invalid or unexpected token/.test(m)) fr = 'Un caractère que JavaScript ne comprend pas : un guillemet pas refermé, ou des guillemets typographiques (« », “ ”) au lieu de " ou \'.';
      else if (/^Unterminated template/.test(m)) fr = 'Un gabarit commencé par ` n\'est pas refermé par un autre `.';
      else if ((mm = /^Identifier '(.+)' has already been declared$/.exec(m))) fr = mm[1] + ' est déjà déclarée plus haut : on ne déclare une variable qu\'une fois. Pour changer sa valeur, écris ' + mm[1] + ' = … sans let.';
      else if (/^Missing initializer in const declaration/.test(m) || /^Complex binding patterns require/.test(m)) fr = 'Une constante reçoit sa valeur dès sa déclaration : const x = … ;';
      else if (/^Invalid left-hand side in assignment/.test(m)) fr = 'À gauche de =, il faut une variable ou une case, pas un calcul. Pour comparer, c\'est ===.';
      else if (/^Cannot create property/.test(m)) fr = 'Un texte ou un nombre ne se modifie pas comme un objet.';
      else if (/^Reduce of empty array/.test(m)) fr = 'reduce sur un tableau vide a besoin d\'une valeur de départ : reduce((acc, x) => …, 0).';
      else if (/^Invalid array length/.test(m)) fr = 'La longueur d\'un tableau est un entier positif.';
      else if (/is not a valid selector/.test(m)) fr = 'Ce sélecteur n\'est pas valide : # devant un id, . devant une classe, sans espace en trop.';
      else if (e.name === 'SyntaxError') fr = 'JavaScript ne comprend pas cette ligne : relis-la caractère par caractère.';
      else if (e.thrown) fr = 'Le programme a lancé cette erreur lui-même, avec throw.';
    }
    var line = e.line || 0;
    return { level: level, name: e.name, message: m, line: line, fr: fr };
  }

  /* ——— Highlighting: never throws, whatever the text ——— */
  var KEYWORDS = /^(let|const|var|if|else|for|of|in|while|do|function|return|break|continue|switch|case|default|true|false|null|undefined|typeof|new|this|throw|class|try|catch|delete|void|NaN|Infinity)$/;
  var BUILTINS = /^(console|Math|JSON|Object|Array|Number|String|Boolean|document|parseInt|parseFloat|isNaN|Error)$/;
  function tokens(code) {
    var s = String(code), out = [], i = 0, prevSig = null;
    function push(type, text) { out.push({ type: type, text: text }); if (type !== 'space' && type !== 'comment') prevSig = { type: type, text: text }; }
    while (i < s.length) {
      var c = s[i], rest = s.slice(i), m;
      if ((m = /^\s+/.exec(rest))) { push('space', m[0]); i += m[0].length; continue; }
      if (rest.slice(0, 2) === '//') { m = /^\/\/[^\n]*/.exec(rest); push('comment', m[0]); i += m[0].length; continue; }
      if (rest.slice(0, 2) === '/*') { var end = s.indexOf('*/', i + 2); var t = end === -1 ? rest : s.slice(i, end + 2); push('comment', t); i += t.length; continue; }
      if (c === '"' || c === "'") { var j = i + 1; while (j < s.length && s[j] !== c && s[j] !== '\n') { if (s[j] === '\\') j++; j++; } if (s[j] === c) j++; push('string', s.slice(i, j)); i = j; continue; }
      if (c === '`') {
        var k = i + 1, depth = 0;
        while (k < s.length) { if (s[k] === '\\') { k += 2; continue; } if (depth === 0 && s[k] === '`') { k++; break; } if (s[k] === '$' && s[k + 1] === '{') { depth++; k += 2; continue; } if (depth > 0 && s[k] === '}') { depth--; k++; continue; } k++; }
        push('string', s.slice(i, k)); i = k; continue;
      }
      if ((m = /^(\d+(\.\d+)?([eE][+-]?\d+)?|\.\d+)/.exec(rest))) { push('number', m[0]); i += m[0].length; continue; }
      if ((m = /^[A-Za-z_$À-ɏ][\w$À-ɏ]*/.exec(rest))) {
        var w = m[0], after = s.slice(i + w.length).replace(/^[ \t]*/, ''), afterDot = prevSig && prevSig.text === '.';
        var type = KEYWORDS.test(w) && !afterDot ? 'keyword' : (afterDot ? (after[0] === '(' ? 'name' : 'prop') : (BUILTINS.test(w) ? 'builtin' : (after[0] === '(' ? 'name' : 'variable')));
        push(type, w); i += w.length; continue;
      }
      if ((m = /^(===|!==|\*\*=|\.\.\.|=>|==|!=|<=|>=|&&|\|\||\?\?|\?\.|\+\+|--|\+=|-=|\*=|\/=|%=|\*\*|[-+*\/%=<>!&|?:^~])/.exec(rest))) { push('operator', m[0]); i += m[0].length; continue; }
      push('punct', c); i++;
    }
    return out;
  }

  root.JPPJs = { run: run, tokens: tokens, inspect: inspect, literal: literal, format: format };
})(typeof globalThis !== 'undefined' ? globalThis : window);
