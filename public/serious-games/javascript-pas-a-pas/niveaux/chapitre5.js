/* JavaScript pas à pas — chapter 5, « Grilles et tableaux d'objets »: grids, arrays of objects, an array
   inside an object, grouping, building, sorting. The chapter students find the hardest: every level starts
   from a concrete table (a seating plan, a timetable, the museum's collection, a class), every program is
   checked on a grid that is not square (2 lines × 5 columns, so that swapping line and column shows - in
   JavaScript, often as a crash: g[3] is undefined), an empty array, a single object, an object with no
   grade and ties. PHP's « fiches » are JavaScript objects (`eleves[1].nom`); sorting is `sort` and its
   comparison formula, the trap being `sort()` without it, which sorts as text.
   Program sources are template literals: a real line break is a line of JavaScript, `\${` and `\`` are the
   program's own. */
(function (C) {
  'use strict';

  /* ——— N35 · a grid ——— */
  C.level({
    id: 'N35', chapter: 5, num: 35, title: 'Une grille', summary: 'g[ligne][colonne] · g.length · g[0].length', notions: ['grille'],
    lessons: {
      grille: {
        title: 'Un tableau de tableaux',
        html: `<p>Au chapitre 4, un tableau rangeait des valeurs dans des cases numérotées. Mais une case peut contenir… <b>un autre tableau</b>. On obtient une <b>grille</b> : des lignes, et dans chaque ligne, des cases.</p>
<p>Exemple : le plan de l'amphithéâtre du muséum, deux rangs de trois places.</p>
<div class="rule"><span class="kw">const</span> places = [<br>  ["A1", "A2", "A3"],  <span class="c">// ligne 0 : le rang A</span><br>  ["B1", "B2", "B3"]   <span class="c">// ligne 1 : le rang B</span><br>];</div>
<p><code>places[1]</code> est <b>toute la ligne 1</b> : le tableau <code>["B1", "B2", "B3"]</code>. Dans cette ligne, on choisit une case avec un <b>deuxième crochet</b> : <code>places[1][2]</code> vaut <code>"B3"</code>.</p>
<p>Lis l'accès <b>de gauche à droite</b>, comme quand tu cherches ta place : d'abord le rang (le premier crochet), ensuite le siège dans ce rang (le deuxième crochet). Les deux numéros commencent à <b>0</b> : <code>places[0][0]</code> est la place en haut à gauche.</p>`,
        example: `const places = [
  ["A1", "A2", "A3"],
  ["B1", "B2", "B3"]
];
console.log(places[1][2]);
console.log(places[0][0]);
console.log(places[1]);`,
        tryit: 'Affiche A2, puis B1. Ouvre « Pas à pas » pour voir la grille et ses deux lignes.'
      },
      lignecolonne: {
        title: 'Ligne d\'abord, colonne ensuite',
        html: `<p>Une grille a des <b>lignes</b> (de haut en bas) et des <b>colonnes</b> (de gauche à droite). L'ordre ne change jamais : <code>g[ligne][colonne]</code>.</p>
<p>Un emploi du temps : une ligne par jour, une colonne par créneau.</p>
<div class="rule"><span class="kw">const</span> edt = [<br>  ["Maths", "Anglais", "JS"],   <span class="c">// ligne 0 : lundi</span><br>  ["SQL", "Sport", "Réseau"]    <span class="c">// ligne 1 : mardi</span><br>];<br><span class="fn">console.log</span>(edt[1][0]);   <span class="c">// mardi, 1er créneau : SQL</span></div>
<ul><li><code>edt.length</code> compte les <b>lignes</b> (ici 2) : c'est le nombre de cases du grand tableau.</li><li><code>edt[0].length</code> compte les cases de la ligne 0, donc les <b>colonnes</b> (ici 3).</li><li>La dernière ligne est <code>edt.length - 1</code>, la dernière colonne <code>edt[0].length - 1</code>.</li></ul>
<p><b>Le piège n°1 du chapitre</b> : inverser les crochets. <code>edt[0][1]</code> (lundi, 2e créneau : Anglais) n'est pas <code>edt[1][0]</code> (mardi, 1er créneau : SQL). Sur une grille qui n'est pas carrée, l'erreur se voit tout de suite : il n'y a que 2 lignes, donc <code>edt[2]</code> vaut <code>undefined</code>, et <code>edt[2][0]</code> arrête le programme : « Cannot read properties of undefined (reading '0') ».</p>`,
        example: `const edt = [
  ["Maths", "Anglais", "JS"],
  ["SQL", "Sport", "Réseau"]
];
console.log(edt[0][1]);
console.log(edt[1][0]);
console.log(\`\${edt.length} lignes, \${edt[0].length} colonnes\`);`,
        tryit: 'Écris console.log(edt[2]); puis console.log(edt[2][0]); et lis l\'erreur : il n\'y a pas de ligne 2.'
      }
    },
    steps: {
      predire: { before: 'grille', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: `const plateau = [
  ["A", "B", "C"],
  ["D", "E", "F"]
];
console.log(plateau[1][0]);`, options: ['D', 'B', 'A', 'E'], hints: ['[1] choisit la deuxième ligne (on compte à partir de 0), puis [0] la première case de cette ligne.'] },
      suivre: { kind: 'trace', ask: 'On descend la colonne 2 du plan : seul le premier crochet change. Remplis l et place après chaque passage sur la ligne place = ….', code: `const col = 2;
let place = "";
for (let l = 0; l < plan.length; l++) {
  place = plan[l][col];
}`, vars: { plan: [['A1', 'A2', 'A3', 'A4'], ['B1', 'B2', 'B3', 'B4'], ['C1', 'C2', 'C3', 'C4']] }, after: 4, watch: ['l', 'place'], hints: ['l vaut 0, puis 1, puis 2 : on change de ligne à chaque tour, et on prend toujours la case 2 de la ligne (la troisième).'] },
      viser: { kind: 'aim', ask: 'Touche la case plateau[2][1].', var: 'plateau', vars: { plateau: [[3, 8, 1, 6], [7, 2, 9, 4], [5, 0, 11, 10]] }, target: '[2][1]', hints: ['Le premier crochet choisit la ligne : [2], la troisième en partant du haut. Le deuxième choisit la case dans cette ligne : [1], la deuxième en partant de la gauche.'] },
      comprendre: {},
      completer: { before: 'lignecolonne', kind: 'complete', ask: 'Affiche la personne assise au rang r (une ligne du plan) et au siège s (une colonne).', template: 'console.log(plan[[]][[]]);', fill: ['[r]', '[s]'], words: ['[r]', '[s]', '[r][s]', '[]', '[0]'], ref: 'console.log(plan[r][s]);', vars: { plan: [['Léa', 'Tom', 'Inès', 'Zoé', 'Hugo'], ['Nora', 'Sami', 'Jade', 'Paul', 'Emma']], r: 1, s: 3 }, hidden: [{ vars: { r: 0, s: 4 }, label: 'r = 0, s = 4 (le plan a 2 rangs et 5 sièges)' }, { vars: { r: 1, s: 0 } }], hints: ['Ligne d\'abord, colonne ensuite : le rang, puis le siège.', 'console.log(plan[…][…]);'] },
      reparer: { kind: 'repair', ask: 'L\'emploi du temps a une ligne par jour et une colonne par créneau. Ce programme doit afficher le cours du jour jour au créneau heure. Il se trompe de case : répare-le.', starter: 'console.log(edt[heure][jour]);', ref: 'console.log(edt[jour][heure]);', vars: { edt: [['Maths', 'Anglais', 'JS', 'JS', 'Sport'], ['Réseau', 'Maths', 'Anglais', 'SQL', 'SQL']], jour: 0, heure: 1 }, hidden: [{ vars: { jour: 1, heure: 4 }, label: 'jour = 1, heure = 4 (2 jours, 5 créneaux)' }, { vars: { jour: 0, heure: 2 } }], traps: ['console.log(edt[jour][1]);'], ir: [{ re: /edt\s*\[\s*heure\s*\]\s*\[\s*jour\s*\]/, text: 'Le premier crochet choisit la <b>ligne</b> : ici, un jour. Le deuxième choisit la colonne : le créneau. <code>edt[jour][heure]</code>.' }], hints: ['Une ligne par jour : quel crochet choisit la ligne ?', 'console.log(edt[jour][…]);'] },
      ecrire1: { kind: 'write', ask: 'Affiche le nombre de lignes de la grille g, puis, sur la ligne suivante, son nombre de colonnes.', ref: `console.log(g.length);
console.log(g[0].length);`, vars: { g: [[4, 7, 1], [2, 9, 5], [8, 3, 6]] }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]] }, label: 'une grille de 2 lignes et 5 colonnes' }, { vars: { g: [[1, 2, 3, 4]] }, label: 'une seule ligne de 4 cases' }], traps: [`console.log(g.length);
console.log(g.length);`], ir: [{ re: /g\.length\s*\)[\s\S]*\bg\.length\s*\)/, text: '<code>g.length</code> compte les lignes. Les colonnes sont les cases d\'une ligne : <code>g[0].length</code>.' }], hints: ['g.length compte les cases du grand tableau, c\'est-à-dire les lignes. Pour les colonnes, compte les cases d\'une ligne.', 'console.log(g.length);\nconsole.log(g[…].length);'] },
      ecrire2: { kind: 'write', ask: 'Affiche la case en bas à droite de la grille g : la dernière ligne, la dernière colonne.', ref: 'console.log(g[g.length - 1][g[0].length - 1]);', vars: { g: [[4, 7, 1], [2, 9, 5], [8, 3, 6]] }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]] }, label: 'une grille de 2 lignes et 5 colonnes' }, { vars: { g: [[11, 12], [13, 14], [15, 16], [17, 18]] }, label: 'une grille de 4 lignes et 2 colonnes' }], traps: ['console.log(g[2][2]);', 'console.log(g[g.length - 1][g.length - 1]);'], ir: [{ re: /g\s*\[\s*2\s*\]\s*\[\s*2\s*\]/, text: 'La grille n\'a pas toujours 3 lignes et 3 colonnes : calcule la dernière ligne avec <code>g.length - 1</code> et la dernière colonne avec <code>g[0].length - 1</code>.' }], hints: ['La dernière ligne porte le numéro g.length - 1 ; la dernière colonne, g[0].length - 1.', 'const dl = g.length - 1;\nconst dc = g[0].length - 1;\nconsole.log(g[dl][…]);'] },
      ecrire3: { kind: 'write', ask: 'La personne du rang r, siège s s\'en va : mets « vide » dans sa case du plan. Affiche ensuite tout le rang r, les noms séparés par une espace.', ref: `plan[r][s] = "vide";
console.log(plan[r].join(" "));`, vars: { plan: [['Léa', 'Tom', 'Inès', 'Zoé', 'Hugo'], ['Nora', 'Sami', 'Jade', 'Paul', 'Emma']], r: 1, s: 1 }, hidden: [{ vars: { r: 0, s: 3 }, label: 'r = 0, s = 3' }, { vars: { r: 1, s: 4 }, label: 'r = 1, s = 4 (le dernier siège)' }], traps: [`plan[s][r] = "vide";
console.log(plan[r].join(" "));`], ir: [{ re: /plan\s*\[\s*s\s*\]\s*\[\s*r\s*\]/, text: 'Le rang est une ligne, le siège une colonne : <code>plan[r][s]</code>, le rang d\'abord.' }], hints: ['On modifie une case comme on la lit : plan[ligne][colonne] = …; puis join assemble la ligne plan[r].', 'plan[r][s] = "vide";\nconsole.log(plan[…].join(" "));'] },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  /* ——— N36 · walking through a grid ——— */
  C.level({
    id: 'N36', chapter: 5, num: 36, title: 'Parcourir une grille', summary: 'for dans for · for…of dans for…of · total par ligne', notions: ['parcours2d'],
    lessons: {
      doublefor: {
        title: 'Deux boucles, l\'une dans l\'autre',
        html: `<p>Pour visiter <b>toutes</b> les cases d'une grille, on lit comme dans un livre : la ligne 0 de gauche à droite, puis la ligne 1, et ainsi de suite. Il faut donc <b>deux boucles</b> : une pour les lignes, et, <b>à l'intérieur</b>, une pour les cases de la ligne.</p>
<div class="rule"><span class="kw">for</span> (<span class="kw">let</span> l = 0; l &lt; g.length; l++) {          <span class="c">// chaque ligne</span><br>  <span class="kw">let</span> texte = "";<br>  <span class="kw">for</span> (<span class="kw">let</span> c = 0; c &lt; g[l].length; c++) {   <span class="c">// chaque case de la ligne</span><br>    texte = texte + g[l][c] + " ";<br>  }<br>  <span class="fn">console.log</span>(texte);   <span class="c">// la ligne est finie : on l'affiche</span><br>}</div>
<p>La boucle intérieure fait <b>tous ses tours</b> pour chaque tour de la boucle extérieure. Avec 2 lignes de 5 cases : l vaut 0 et c va de 0 à 4, puis l vaut 1 et c repart de 0 jusqu'à 4. Soit 2 × 5 = 10 passages.</p>
<p><b>Le piège</b> : la boucle des colonnes s'arrête à <code>g[l].length</code>, le nombre de cases <b>de la ligne</b>. Avec <code>g.length</code>, elle s'arrête au nombre de lignes : sur une grille carrée on ne voit rien, sur une grille de 2 lignes et 5 colonnes, il manque 3 colonnes.</p>`,
        example: `const g = [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]];
for (let l = 0; l < g.length; l++) {
  let texte = "";
  for (let c = 0; c < g[l].length; c++) {
    texte = texte + g[l][c] + " ";
  }
  console.log(texte);
}`,
        tryit: 'Remplace g[l].length par g.length : combien de colonnes restent ? Ouvre « Pas à pas » pour suivre l et c.'
      },
      forofdouble: {
        title: 'for…of dans for…of, et où remettre à zéro',
        html: `<p>Avec <code>for…of</code>, plus besoin de numéros : chaque tour de la boucle extérieure donne <b>une ligne entière</b> (un tableau), et la boucle intérieure parcourt ce tableau.</p>
<div class="rule"><span class="kw">let</span> total = 0;                  <span class="c">// total général : avant les DEUX boucles</span><br><span class="kw">for</span> (<span class="kw">const</span> ligne <span class="kw">of</span> g) {<br>  <span class="kw">let</span> somme = 0;                <span class="c">// total de la ligne : remis à 0 à chaque ligne</span><br>  <span class="kw">for</span> (<span class="kw">const</span> valeur <span class="kw">of</span> ligne) {<br>    somme = somme + valeur;<br>    total = total + valeur;<br>  }<br>  <span class="fn">console.log</span>(somme);         <span class="c">// après la boucle intérieure</span><br>}<br><span class="fn">console.log</span>(\`Total : \${total}\`);</div>
<p>Retiens bien <b>la place de chaque ligne</b> :</p>
<ul><li>ce qui compte <b>toute la grille</b> se prépare avant les deux boucles et s'affiche après les deux ;</li><li>ce qui compte <b>une ligne</b> se remet à zéro au début de la boucle extérieure et s'affiche à sa fin, après la boucle intérieure.</li></ul>
<p>Si <code>let somme = 0;</code> est placé avant les deux boucles, la ligne 1 ajoute ses cases au total de la ligne 0 : les totaux grossissent au lieu de recommencer.</p>`,
        example: `const g = [[2, 4, 6], [1, 1, 1]];
let total = 0;
for (const ligne of g) {
  let somme = 0;
  for (const valeur of ligne) {
    somme = somme + valeur;
    total = total + valeur;
  }
  console.log(somme);
}
console.log(\`Total : \${total}\`);`,
        tryit: 'Déplace let somme = 0; tout en haut, avant le premier for : que deviennent les totaux ?'
      }
    },
    steps: {
      predire: { before: 'doublefor', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: `const g = [[1, 2, 3], [4, 5, 6]];
for (let l = 0; l < g.length; l++) {
  let texte = "";
  for (let c = 0; c < g[l].length; c++) {
    texte = texte + g[l][c] + " ";
  }
  console.log(texte);
}`, options: ['1 2 3\n4 5 6', '1 4\n2 5\n3 6', '1 2\n4 5', '6 5 4\n3 2 1'], hints: ['La boucle extérieure choisit la ligne, la boucle intérieure parcourt toute cette ligne avant de passer à la suivante.'] },
      suivre: { kind: 'trace', ask: 'Remplis le tableau : l, c et total après chaque passage sur la ligne total = … de la boucle intérieure.', code: `let total = 0;
for (let l = 0; l < g.length; l++) {
  for (let c = 0; c < g[l].length; c++) {
    total = total + g[l][c];
  }
}
console.log(total);`, vars: { g: [[5, 2, 1], [3, 4, 6]] }, after: 4, watch: ['l', 'c', 'total'], hints: ['Pour l = 0, c vaut 0, 1, 2 ; puis l passe à 1 et c repart de 0. total n\'est jamais remis à zéro.'] },
      viser: { kind: 'aimw', ask: 'Écris l\'accès à la case allumée de la grille g (par exemple g[0][2]).', var: 'g', vars: { g: [[12, 7, 30, 4, 18], [9, 25, 3, 16, 21]] }, target: '[1][3]', hints: ['Compte la ligne à partir de 0 en partant du haut, puis la case à partir de 0 en partant de la gauche : g[ligne][colonne].'] },
      comprendre: {},
      completer: { before: 'forofdouble', kind: 'complete', ask: 'Affiche le total de toutes les cases de la grille g.', template: `let total = 0;
for (const [[]] of g) {
  for (const valeur of [[]]) {
    total = total + [[]];
  }
}
console.log(total);`, fill: ['ligne', 'ligne', 'valeur'], words: ['ligne', 'valeur', 'g', 'total', 'g[ligne]'], ref: `let total = 0;
for (const ligne of g) {
  for (const valeur of ligne) {
    total = total + valeur;
  }
}
console.log(total);`, vars: { g: [[2, 4, 6], [1, 1, 1], [10, 0, 5]] }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]] }, label: 'une grille de 2 lignes et 5 colonnes' }, { vars: { g: [] }, label: 'une grille vide' }, { vars: { g: [[7]] }, label: 'une seule case' }], hints: ['La boucle extérieure donne une ligne, la boucle intérieure parcourt cette ligne case par case.', 'for (const ligne of g) {\n  for (const valeur of ligne) { … }\n}'] },
      reparer: { kind: 'repair', ask: 'Ce programme doit afficher le total de chaque ligne, un par ligne. Les totaux grossissent d\'une ligne à l\'autre : répare-le.', starter: `let somme = 0;
for (const ligne of g) {
  for (const valeur of ligne) {
    somme = somme + valeur;
  }
  console.log(somme);
}`, ref: `for (const ligne of g) {
  let somme = 0;
  for (const valeur of ligne) {
    somme = somme + valeur;
  }
  console.log(somme);
}`, vars: { g: [[2, 4, 6], [1, 1, 1], [10, 0, 5]] }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]] }, label: 'une grille de 2 lignes et 5 colonnes' }, { vars: { g: [[3, 3], [0, 0]] } }], traps: [`for (let l = 0; l < g.length; l++) {
  let somme = 0;
  for (let c = 0; c < g.length; c++) {
    somme = somme + g[l][c];
  }
  console.log(somme);
}`], ir: [{ re: /\bc\s*<\s*g\.length/, text: 'La boucle des colonnes doit s\'arrêter au nombre de cases <b>de la ligne</b> : <code>g[l].length</code>. <code>g.length</code> est le nombre de lignes.' }], hints: ['Le total d\'une ligne doit repartir de 0 au début de chaque ligne : où faut-il placer let somme = 0; ?', 'for (const ligne of g) {\n  let somme = 0;\n  for … \n  console.log(somme);\n}'] },
      ecrire1: { kind: 'write', ask: 'Affiche la grille g ligne par ligne : une ligne de la grille par ligne affichée, les cases séparées par une espace.', ref: `for (const ligne of g) {
  console.log(ligne.join(" "));
}`, vars: { g: [['A', 'B', 'C'], ['D', 'E', 'F'], ['G', 'H', 'I']] }, hidden: [{ vars: { g: [['a', 'b', 'c', 'd', 'e'], ['f', 'g', 'h', 'i', 'j']] }, label: 'une grille de 2 lignes et 5 colonnes' }, { vars: { g: [['X']] }, label: 'une seule case' }], traps: [`for (let l = 0; l < g.length; l++) {
  let texte = "";
  for (let c = 0; c < g.length; c++) {
    texte = texte + g[l][c] + " ";
  }
  console.log(texte);
}`], ir: [{ re: /\bc\s*<\s*g\.length/, text: 'Les colonnes s\'arrêtent à <code>g[l].length</code>, le nombre de cases de la ligne, pas à <code>g.length</code>.' }], hints: ['Une boucle sur les lignes ; chaque ligne est un tableau, que join assemble d\'un coup. (Avec deux boucles, construis un texte et affiche-le après la boucle intérieure.)', 'for (const ligne of g) {\n  console.log(ligne.join(" "));\n}'] },
      ecrire2: { kind: 'write', ask: 'Bataille navale : la grille g contient « X » pour une case touchée et « . » pour l\'eau. Affiche le nombre de cases touchées.', ref: `let n = 0;
for (const ligne of g) {
  for (const valeur of ligne) {
    if (valeur === "X") {
      n++;
    }
  }
}
console.log(n);`, vars: { g: [['X', '.', '.'], ['.', 'X', 'X'], ['.', '.', '.']] }, hidden: [{ vars: { g: [['.', '.', '.', '.', 'X'], ['X', '.', '.', 'X', 'X']] }, label: 'une grille de 2 lignes et 5 colonnes' }, { vars: { g: [['.', '.'], ['.', '.']] }, label: 'aucune case touchée' }], traps: [`let n = 0;
for (let l = 0; l < g.length; l++) {
  for (let c = 0; c < g.length; c++) {
    if (g[l][c] === "X") {
      n++;
    }
  }
}
console.log(n);`], ir: [{ re: /\bc\s*<\s*g\.length/, text: 'Les colonnes s\'arrêtent à <code>g[l].length</code>, pas à <code>g.length</code> (le nombre de lignes).' }], hints: ['Un compteur préparé avant les deux boucles, augmenté de 1 quand la case vaut "X".', 'let n = 0;\nfor (const ligne of g) {\n  for (const valeur of ligne) {\n    if (…) { n++; }\n  }\n}\nconsole.log(n);'] },
      ecrire3: { kind: 'write', ask: 'Affiche le total de chaque ligne de g, un par ligne, puis une dernière ligne « Total : » suivi du total de toute la grille.', ref: `let total = 0;
for (const ligne of g) {
  let somme = 0;
  for (const valeur of ligne) {
    somme = somme + valeur;
  }
  console.log(somme);
  total = total + somme;
}
console.log(\`Total : \${total}\`);`, vars: { g: [[2, 4, 6], [1, 1, 1], [10, 0, 5]] }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]] }, label: 'une grille de 2 lignes et 5 colonnes' }, { vars: { g: [[0, 0], [5, 5]] } }], traps: [`let total = 0;
for (let l = 0; l < g.length; l++) {
  let somme = 0;
  for (let c = 0; c < g.length; c++) {
    somme = somme + g[l][c];
  }
  console.log(somme);
  total = total + somme;
}
console.log(\`Total : \${total}\`);`], ir: [{ re: /\bc\s*<\s*g\.length/, text: 'Les colonnes s\'arrêtent à <code>g[l].length</code>, pas à <code>g.length</code>.' }], hints: ['Deux totaux : celui de la ligne, remis à 0 à chaque ligne, et celui de la grille, préparé une seule fois avant les deux boucles.', 'let total = 0;\nfor (const ligne of g) {\n  let somme = 0;\n  …\n  console.log(somme);\n  total = total + somme;\n}\nconsole.log(`Total : ${total}`);'] },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  C.mastery({
    id: 'M15', chapter: 5, title: 'Grilles', covers: ['N35', 'N36'], draw: 3,
    pool: [
      { ask: 'Affiche la case de la ligne l et de la colonne c de la grille g.', ref: 'console.log(g[l][c]);', vars: { g: [[4, 7, 1], [2, 9, 5], [8, 3, 6]], l: 1, c: 1 }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]], l: 0, c: 4 }, label: '2 lignes, 5 colonnes, l = 0, c = 4' }, { vars: { l: 2, c: 0 } }], traps: ['console.log(g[c][l]);'], hints: ['Ligne d\'abord, colonne ensuite.', 'console.log(g[…][…]);'] },
      { ask: 'Affiche le nombre de cases de la grille g (lignes × colonnes).', ref: 'console.log(g.length * g[0].length);', vars: { g: [[4, 7, 1], [2, 9, 5], [8, 3, 6]] }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]] }, label: '2 lignes, 5 colonnes' }, { vars: { g: [[1], [2], [3], [4]] }, label: '4 lignes, 1 colonne' }], traps: ['console.log(g.length * g.length);'], hints: ['g.length compte les lignes, g[0].length les colonnes.', 'console.log(g.length * g[…].length);'] },
      { ask: 'Affiche la dernière ligne de la grille g, les cases séparées par une espace.', ref: 'console.log(g[g.length - 1].join(" "));', vars: { g: [[4, 7, 1], [2, 9, 5], [8, 3, 6]] }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]] }, label: '2 lignes seulement' }, { vars: { g: [[1, 2], [3, 4], [5, 6], [7, 8]] }, label: '4 lignes' }], traps: ['console.log(g[2].join(" "));'], hints: ['La dernière ligne porte le numéro g.length - 1 ; join l\'assemble.', 'console.log(g[g.length - 1].join(" "));'] },
      { ask: 'Affiche le total de la colonne c de la grille g (une case par ligne, toujours à la colonne c).', ref: `let total = 0;
for (const ligne of g) {
  total = total + ligne[c];
}
console.log(total);`, vars: { g: [[1, 2, 3], [2, 5, 6], [3, 6, 9]], c: 1 }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]], c: 3 }, label: '2 lignes, 5 colonnes, c = 3' }, { vars: { c: 0 } }], traps: [`let total = 0;
for (const valeur of g[c]) {
  total = total + valeur;
}
console.log(total);`], ir: [{ re: /of\s+g\s*\[\s*c\s*\]/, text: '<code>g[c]</code> est une <b>ligne</b> entière. Une colonne, c\'est une case dans chaque ligne : <code>ligne[c]</code>.' }], hints: ['Une colonne se lit en descendant : une boucle sur les lignes, et dans chaque ligne la case c.', 'let total = 0;\nfor (const ligne of g) {\n  total = total + ligne[…];\n}\nconsole.log(total);'] },
      { ask: 'Affiche les quatre coins de la grille g, un par ligne : en haut à gauche, en haut à droite, en bas à gauche, en bas à droite.', ref: `const dl = g.length - 1;
const dc = g[0].length - 1;
console.log(g[0][0]);
console.log(g[0][dc]);
console.log(g[dl][0]);
console.log(g[dl][dc]);`, vars: { g: [[4, 7, 1], [2, 9, 5], [8, 3, 6]] }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]] }, label: '2 lignes, 5 colonnes' }, { vars: { g: [[1, 2], [3, 4], [5, 6], [7, 8]] }, label: '4 lignes, 2 colonnes' }], traps: [`const dl = g.length - 1;
const dc = g.length - 1;
console.log(g[0][0]);
console.log(g[0][dc]);
console.log(g[dl][0]);
console.log(g[dl][dc]);`], hints: ['Calcule d\'abord la dernière ligne (g.length - 1) et la dernière colonne (g[0].length - 1).', 'const dl = g.length - 1;\nconst dc = g[0].length - 1;\nconsole.log(g[0][0]);\n…'] },
      { ask: 'Affiche le total de toutes les cases de la grille g.', ref: `let total = 0;
for (const ligne of g) {
  for (const valeur of ligne) {
    total = total + valeur;
  }
}
console.log(total);`, vars: { g: [[4, 7, 1], [2, 9, 5], [8, 3, 6]] }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]] }, label: '2 lignes, 5 colonnes' }, { vars: { g: [] }, label: 'une grille vide' }], traps: [`let total = 0;
for (let l = 0; l < g.length; l++) {
  for (let c = 0; c < g.length; c++) {
    total = total + g[l][c];
  }
}
console.log(total);`], hints: ['Deux boucles imbriquées, un total préparé avant les deux.', 'let total = 0;\nfor (const ligne of g) {\n  for (const valeur of ligne) { … }\n}\nconsole.log(total);'] },
      { ask: 'La grille t contient des relevés de température (une ligne par jour, une colonne par heure). Affiche la plus haute température.', ref: `let max = t[0][0];
for (const ligne of t) {
  for (const v of ligne) {
    if (v > max) {
      max = v;
    }
  }
}
console.log(max);`, vars: { t: [[12, 15, 9], [14, 18, 11]] }, hidden: [{ vars: { t: [[-5, -2, -8, -1, -3], [-6, -4, -9, -7, -2]] }, label: 'des températures toutes négatives' }, { vars: { t: [[3], [7], [5]] } }], traps: [`let max = 0;
for (const ligne of t) {
  for (const v of ligne) {
    if (v > max) {
      max = v;
    }
  }
}
console.log(max);`], ir: [{ re: /\bmax\s*=\s*0\s*;/, text: 'Si toutes les températures sont négatives, <code>max = 0</code> n\'est jamais dépassé. Pars d\'une vraie case : <code>t[0][0]</code>.' }], hints: ['Le maximum part d\'une vraie case de la grille, t[0][0], puis on visite toutes les cases.', 'let max = t[0][0];\nfor (const ligne of t) {\n  for (const v of ligne) {\n    if (v > max) { … }\n  }\n}\nconsole.log(max);'] },
      { ask: 'Affiche le numéro (à partir de 0) de la ligne de g dont le total est le plus grand. En cas d\'égalité, la première.', ref: `let best = 0;
let bestTotal = 0;
for (let l = 0; l < g.length; l++) {
  let somme = 0;
  for (const valeur of g[l]) {
    somme = somme + valeur;
  }
  if (l === 0 || somme > bestTotal) {
    best = l;
    bestTotal = somme;
  }
}
console.log(best);`, vars: { g: [[1, 2, 3], [9, 0, 4], [2, 2, 2]] }, hidden: [{ vars: { g: [[5, 5, 0, 0, 0], [2, 2, 2, 2, 2]] }, label: 'deux lignes au même total' }, { vars: { g: [[1, 1], [0, 0], [3, 4]] } }], traps: [`let best = 0;
let bestTotal = 0;
for (let l = 0; l < g.length; l++) {
  let somme = 0;
  for (const valeur of g[l]) {
    somme = somme + valeur;
  }
  if (l === 0 || somme >= bestTotal) {
    best = l;
    bestTotal = somme;
  }
}
console.log(best);`], hints: ['Pour chaque ligne, son total (remis à 0 à chaque ligne) ; garde le numéro de la meilleure ligne et son total. Avec > strict, la première reste en cas d\'égalité.', 'let best = 0;\nlet bestTotal = 0;\nfor (let l = 0; l < g.length; l++) {\n  let somme = 0;\n  …\n  if (l === 0 || somme > bestTotal) { … }\n}\nconsole.log(best);'] },
      { ask: 'Mets « X » dans la case de la ligne l, colonne c de la grille g, puis affiche la grille, une ligne par ligne, les cases collées.', ref: `g[l][c] = "X";
for (const ligne of g) {
  console.log(ligne.join(""));
}`, vars: { g: [['.', '.', '.'], ['.', '.', '.'], ['.', '.', '.']], l: 2, c: 2 }, hidden: [{ vars: { g: [['.', '.', '.', '.', '.'], ['.', '.', '.', '.', '.']], l: 0, c: 3 }, label: '2 lignes, 5 colonnes, l = 0, c = 3' }, { vars: { l: 1, c: 0 } }], traps: [`g[c][l] = "X";
for (const ligne of g) {
  console.log(ligne.join(""));
}`], hints: ['On écrit dans une case comme on la lit : g[ligne][colonne] = "X";', 'g[l][c] = "X";\nfor (const ligne of g) {\n  console.log(ligne.join(""));\n}'] },
      { ask: 'Affiche combien de cases de la grille g valent v.', ref: `let n = 0;
for (const ligne of g) {
  for (const valeur of ligne) {
    if (valeur === v) {
      n++;
    }
  }
}
console.log(n);`, vars: { g: [[1, 0, 1], [0, 1, 1], [1, 0, 0]], v: 1 }, hidden: [{ vars: { g: [[1, 0, 1, 1, 1], [0, 0, 0, 1, 1]] }, label: '2 lignes, 5 colonnes' }, { vars: { v: 7 }, label: 'v = 7 (aucune case)' }], traps: [`let n = 0;
for (let l = 0; l < g.length; l++) {
  for (let c = 0; c < g.length; c++) {
    if (g[l][c] === v) {
      n++;
    }
  }
}
console.log(n);`], hints: ['Un compteur, deux boucles, un if.', 'let n = 0;\nfor (const ligne of g) {\n  for (const valeur of ligne) {\n    if (valeur === v) { n++; }\n  }\n}\nconsole.log(n);'] }
    ]
  });

  C.flash({
    id: 'E13', chapter: 5, title: 'Grilles', covers: ['N35', 'N36'],
    pool: [
      { code: 'console.log(g[1][0]);', vars: { g: [[4, 7], [2, 9]] }, options: ['2', '7', '4', '9'] },
      { code: 'console.log(g.length);', vars: { g: [[1, 2, 3], [4, 5, 6]] }, options: ['2', '3', '6', '1'] },
      { code: 'console.log(g[0].length);', vars: { g: [[1, 2, 3], [4, 5, 6]] }, options: ['3', '2', '6', '1'] },
      { code: 'console.log(g[0][2] + g[1][0]);', vars: { g: [[1, 2, 3], [4, 5, 6]] }, options: ['7', '5', '6', '9'] },
      { code: `let texte = "";
for (let c = 0; c < 2; c++) {
  for (let l = 0; l < 2; l++) {
    texte = texte + g[l][c];
  }
  texte = texte + " ";
}
console.log(texte);`, vars: { g: [[1, 2], [3, 4]] }, options: ['13 24', '12 34', '1234', '31 42'] },
      { code: `let t = 0;
for (const ligne of g) {
  for (const v of ligne) {
    t = t + v;
  }
}
console.log(t);`, vars: { g: [[1, 2, 3], [4, 5, 6]] }, options: ['21', '6', '15', '9'] },
      { code: `for (const ligne of g) {
  let s = 0;
  for (const v of ligne) {
    s = s + v;
  }
  console.log(s);
}`, vars: { g: [[1, 2, 3], [4, 5, 6]] }, options: ['6\n15', '6\n21', '21', '5\n7\n9'] },
      { code: `let s = 0;
for (const ligne of g) {
  for (const v of ligne) {
    s = s + v;
  }
  console.log(s);
}`, vars: { g: [[1, 2, 3], [4, 5, 6]] }, options: ['6\n21', '6\n15', '21', '15'] },
      { code: `let n = 0;
for (let l = 0; l < 2; l++) {
  for (let c = 0; c < 5; c++) {
    n++;
  }
}
console.log(n);`, options: ['10', '7', '5', '12'] },
      { code: `g[1].push(7);
console.log(g[1].length);`, vars: { g: [[1, 2], [3, 4]] }, options: ['3', '2', '7', '5'] },
      { code: `g[0] = [9, 9];
console.log(g[0][1], g[1][1]);`, vars: { g: [[1, 2], [3, 4]] }, options: ['9 4', '9 2', '2 4', '9 9'] },
      { code: 'console.log(g[2]);', vars: { g: [[1, 2], [3, 4]] }, options: ['undefined', '[ 3, 4 ]', '0', 'null'] },
      { code: 'console.log(g[g.length - 1][0]);', vars: { g: [[5, 6], [7, 8], [9, 1]] }, options: ['9', '7', '1', '5'] },
      { code: `let n = 0;
for (const ligne of g) {
  for (const v of ligne) {
    if (v > 4) {
      n++;
    }
  }
}
console.log(n);`, vars: { g: [[3, 8, 4], [5, 1, 9]] }, options: ['3', '4', '2', '6'] }
    ]
  });

  /* ——— N37 · an array of objects ——— */
  C.level({
    id: 'N37', chapter: 5, num: 37, title: 'Un tableau d\'objets', summary: 'eleves[1].nom · for (const e of eleves) · e.note', notions: ['enregistrements'],
    lessons: {
      fiche: {
        title: 'Un objet par élève',
        html: `<p>Au chapitre 4, un objet rangeait des informations sous des noms : c'est une <b>fiche</b>.</p>
<div class="rule"><span class="kw">const</span> eleve = { nom: "Léa", note: 14 };<br><span class="fn">console.log</span>(eleve.nom);   <span class="c">// Léa</span></div>
<p>Une classe, c'est <b>un tableau d'objets</b> : une case par élève, et dans chaque case, un objet entier.</p>
<div class="rule"><span class="kw">const</span> eleves = [<br>  { nom: "Léa", note: 14 },    <span class="c">// case 0</span><br>  { nom: "Tom", note: 9 },     <span class="c">// case 1</span><br>  { nom: "Inès", note: 17 }    <span class="c">// case 2</span><br>];<br><span class="fn">console.log</span>(eleves[1].nom);   <span class="c">// Tom</span></div>
<p>Lis l'accès <b>de gauche à droite</b> :</p>
<ul><li><code>eleves</code> : toute la classe ;</li><li><code>eleves[1]</code> : l'objet de Tom, tout l'objet ;</li><li><code>eleves[1].nom</code> : dans l'objet de Tom, la propriété <code>nom</code>.</li></ul>
<p>Le crochet est un <b>numéro</b> (quel élève, à partir de 0), le point une <b>propriété</b> (quelle information). C'est une grille dont les colonnes portent des noms.</p>`,
        example: `const eleves = [
  { nom: "Léa", note: 14 },
  { nom: "Tom", note: 9 },
  { nom: "Inès", note: 17 }
];
console.log(\`\${eleves[1].nom} a \${eleves[1].note}\`);
console.log(eleves[1]);`,
        tryit: 'Affiche la note d\'Inès. Puis écris console.log("Élève : " + eleves[1]); : un objet collé à un texte devient [object Object].'
      },
      forof: {
        title: 'Parcourir les objets : for…of',
        html: `<p>Pour traiter tous les élèves, on parcourt le tableau. À chaque tour, <code>e</code> reçoit <b>un objet entier</b> :</p>
<div class="rule"><span class="kw">for</span> (<span class="kw">const</span> e <span class="kw">of</span> eleves) {<br>  <span class="fn">console.log</span>(\`\${e.nom} : \${e.note}\`);<br>}</div>
<p>Au premier tour, <code>e</code> est l'objet de Léa, donc <code>e.nom</code> vaut « Léa ». Au deuxième tour, c'est l'objet de Tom. Dans la boucle, plus de numéro : <code>e</code> remplace <code>eleves[i]</code>.</p>
<p>Les trois erreurs les plus fréquentes :</p>
<ul><li><code>"Élève : " + e</code> affiche « Élève : [object Object] » : <code>e</code> est un objet, pas un texte. Choisis une propriété : <code>e.nom</code>.</li><li><code>e[nom]</code> : sans guillemets, JavaScript cherche une <b>variable</b> nom, et s'arrête sur « nom is not defined ». On écrit <code>e.nom</code>, ou <code>e["nom"]</code> avec des guillemets.</li><li><code>eleves.note</code> vaut <code>undefined</code> : le tableau n'a que des cases 0, 1, 2… La propriété <code>note</code> est dans chaque objet, pas dans le tableau.</li></ul>`,
        example: `const eleves = [
  { nom: "Léa", note: 14 },
  { nom: "Tom", note: 9 }
];
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}
console.log(eleves.note);`,
        tryit: 'Écris e[nom] à la place de e.nom et lis l\'erreur. Remplace e.nom par e : que s\'affiche-t-il ?'
      }
    },
    steps: {
      predire: { before: 'fiche', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: `const eleves = [
  { nom: "Léa", note: 14 },
  { nom: "Tom", note: 9 }
];
console.log(eleves[1].nom);`, options: ['Tom', 'Léa', '9', '{ nom: \'Tom\', note: 9 }'], hints: ['[1] choisit le deuxième objet (on compte à partir de 0), puis .nom la propriété nom de cet objet.'] },
      suivre: { before: 'forof', kind: 'trace', ask: 'À chaque tour, e est un objet entier. Remplis nom et total après chaque passage sur la ligne total = ….', code: `let total = 0;
let nom = "";
for (const e of eleves) {
  nom = e.nom;
  total = total + e.note;
}
console.log(total);`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, after: 5, watch: ['nom', 'total'], hints: ['Premier tour : e est l\'objet de Léa, donc nom vaut Léa et on ajoute 14 au total.'] },
      viser: { kind: 'aim', ask: 'Touche la case eleves[2].note.', var: 'eleves', vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }, { nom: 'Zoé', note: 11 }] }, target: '[2].note', hints: ['[2] : le troisième objet en partant du haut. Puis, dans cet objet, la propriété note.'] },
      comprendre: {},
      completer: { kind: 'complete', ask: 'Affiche chaque élève sous la forme « Léa : 14 », un par ligne.', template: `for (const [[]] of eleves) {
  console.log(\`\${[[]]} : \${[[]]}\`);
}`, fill: ['e', 'e.nom', 'e.note'], words: ['e', 'e.nom', 'e.note', 'eleves', 'e[nom]', 'eleves.nom'], ref: `for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', note: 20 }] }, label: 'un seul élève' }, { vars: { eleves: [] }, label: 'une classe vide' }, { vars: { eleves: [{ nom: 'Nora', note: 8 }, { nom: 'Sami', note: 12 }] } }], hints: ['e reçoit un objet ; on lit ses propriétés avec un point.', 'for (const e of eleves) {\n  console.log(`${e.nom} : ${e.…}`);\n}'] },
      reparer: { kind: 'repair', ask: 'Ce programme doit afficher le nom de chaque élève, un par ligne. JavaScript s\'arrête sur une erreur : répare-le.', starter: `for (const e of eleves) {
  console.log(e[nom]);
}`, ref: `for (const e of eleves) {
  console.log(e.nom);
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', note: 20 }] }, label: 'un seul élève' }, { vars: { eleves: [{ nom: 'Nora', note: 8 }, { nom: 'Sami', note: 12 }, { nom: 'Jade', note: 15 }, { nom: 'Paul', note: 10 }, { nom: 'Emma', note: 13 }] }, label: 'cinq élèves' }], traps: [`for (let i = 0; i < 3; i++) {
  console.log(eleves[i].nom);
}`], ir: [{ re: /\be\s*\[\s*nom\s*\]/, text: 'Sans guillemets, <code>nom</code> est pris pour une variable. Une propriété se lit avec un point : <code>e.nom</code> (ou <code>e["nom"]</code>).' }, { re: /<\s*3\s*;/, text: 'La classe n\'a pas toujours 3 élèves : <code>for…of</code> (ou <code>eleves.length</code>) s\'adapte au tableau.' }], hints: ['Lis l\'erreur : JavaScript ne connaît pas de variable « nom ». Comment lit-on une propriété ?', 'console.log(e.nom);'] },
      ecrire1: { kind: 'write', ask: 'Affiche l\'objet de l\'élève numéro i sur trois lignes : « Nom : Tom », « Note : 9 », « Absences : 5 ».', ref: `console.log(\`Nom : \${eleves[i].nom}\`);
console.log(\`Note : \${eleves[i].note}\`);
console.log(\`Absences : \${eleves[i].absences}\`);`, vars: { eleves: [{ nom: 'Léa', note: 14, absences: 2 }, { nom: 'Tom', note: 9, absences: 5 }, { nom: 'Inès', note: 17, absences: 0 }, { nom: 'Zoé', note: 11, absences: 1 }], i: 1 }, hidden: [{ vars: { i: 0 }, label: 'i = 0 (le premier objet)' }, { vars: { i: 3 }, label: 'i = 3 (le dernier objet)' }], traps: [`console.log(\`Nom : \${eleves[1].nom}\`);
console.log(\`Note : \${eleves[1].note}\`);
console.log(\`Absences : \${eleves[1].absences}\`);`], ir: [{ re: /eleves\s*\[\s*1\s*\]/, text: 'Le numéro de l\'élève est dans <code>i</code> : <code>eleves[i].nom</code>.' }], hints: ['Le numéro de l\'objet est i ; dans l\'objet, les propriétés nom, note et absences.', 'console.log(`Nom : ${eleves[i].nom}`);\nconsole.log(`Note : ${…}`);'] },
      ecrire2: { kind: 'write', ask: 'Affiche chaque spécimen de la collection sous la forme « Trilobite (1911) », un par ligne.', ref: `for (const s of specimens) {
  console.log(\`\${s.nom} (\${s.annee})\`);
}`, vars: { specimens: [{ nom: 'Trilobite', annee: 1911 }, { nom: 'Loup gris', annee: 1954 }, { nom: 'Ammonite', annee: 1898 }, { nom: 'Aigle royal', annee: 1987 }] }, hidden: [{ vars: { specimens: [{ nom: 'Lynx', annee: 2003 }, { nom: 'Quartz', annee: 1930 }] }, label: 'deux spécimens seulement' }, { vars: { specimens: [{ nom: 'Dodo', annee: 1880 }, { nom: 'Lynx', annee: 2003 }, { nom: 'Quartz', annee: 1930 }, { nom: 'Mammouth', annee: 1902 }, { nom: 'Opale', annee: 1975 }, { nom: 'Hibou', annee: 2011 }] }, label: 'six spécimens' }], traps: [`for (let i = 0; i < 4; i++) {
  console.log(\`\${specimens[i].nom} (\${specimens[i].annee})\`);
}`], hints: ['for…of donne chaque objet ; affiche ses propriétés nom et annee.', 'for (const s of specimens) {\n  console.log(`${s.nom} (${…})`);\n}'] },
      ecrire3: { kind: 'write', ask: 'Affiche « Premier : » suivi du nom du premier spécimen du tableau, puis, sur la ligne suivante, « Dernier : » suivi du nom du dernier.', ref: `console.log(\`Premier : \${specimens[0].nom}\`);
console.log(\`Dernier : \${specimens[specimens.length - 1].nom}\`);`, vars: { specimens: [{ nom: 'Trilobite', annee: 1911 }, { nom: 'Loup gris', annee: 1954 }, { nom: 'Ammonite', annee: 1898 }, { nom: 'Aigle royal', annee: 1987 }] }, hidden: [{ vars: { specimens: [{ nom: 'Quartz', annee: 1930 }] }, label: 'un seul spécimen' }, { vars: { specimens: [{ nom: 'Dodo', annee: 1880 }, { nom: 'Lynx', annee: 2003 }, { nom: 'Quartz', annee: 1930 }, { nom: 'Mammouth', annee: 1902 }, { nom: 'Opale', annee: 1975 }, { nom: 'Hibou', annee: 2011 }] }, label: 'six spécimens' }], traps: [`console.log(\`Premier : \${specimens[0].nom}\`);
console.log(\`Dernier : \${specimens[3].nom}\`);`], hints: ['Le dernier objet porte le numéro specimens.length - 1.', 'console.log(`Premier : ${specimens[0].nom}`);\nconsole.log(`Dernier : ${specimens[specimens.length - 1].…}`);'] },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  /* ——— N38 · filtering and totalling objects ——— */
  C.level({
    id: 'N38', chapter: 5, num: 38, title: 'Filtrer et totaliser des objets', summary: 'if (s.salle === …) · total d\'une propriété · moyenne', notions: ['filtrer2d'],
    lessons: {
      filtre: {
        title: 'Garder certains objets',
        html: `<p>Souvent, on ne veut pas tous les objets, mais seulement <b>ceux qui remplissent une condition</b> : les spécimens de la salle R1, les élèves qui ont la moyenne… On parcourt le tableau et on met un <code>if</code> sur <b>une propriété de l'objet</b> :</p>
<div class="rule"><span class="kw">for</span> (<span class="kw">const</span> s <span class="kw">of</span> specimens) {<br>  <span class="kw">if</span> (s.salle === "R1") {<br>    <span class="fn">console.log</span>(s.nom);<br>  }<br>}</div>
<p>Le test porte sur <code>s.salle</code>, une propriété précise de l'objet, jamais sur <code>s</code> tout entier. Et ce qu'on affiche est une autre propriété du même objet : <code>s.nom</code>.</p>
<p>Pour dire « Aucun » quand rien ne correspond, il faut un <b>compteur</b> : on compte les objets gardés, et c'est <b>après la boucle</b> qu'on regarde s'il vaut 0. Un <code>else</code> dans la boucle afficherait « Aucun » à chaque objet qui ne correspond pas.</p>`,
        example: `const specimens = [
  { nom: "Trilobite", salle: "R1" },
  { nom: "Loup gris", salle: "R3" },
  { nom: "Ammonite", salle: "R1" }
];
let n = 0;
for (const s of specimens) {
  if (s.salle === "R1") {
    console.log(s.nom);
    n++;
  }
}
if (n === 0) {
  console.log("Aucun");
}`,
        tryit: 'Remplace "R1" par "R5" dans le if : seul « Aucun » s\'affiche, une seule fois.'
      },
      somme: {
        title: 'Additionner une propriété des objets gardés',
        html: `<p>Pour additionner une information des objets gardés (la valeur des spécimens d'une salle, les notes des élèves sans absence), on prépare un total <b>avant</b> la boucle et on lui ajoute <b>la propriété</b> qui nous intéresse :</p>
<div class="rule"><span class="kw">let</span> total = 0;<br><span class="kw">let</span> n = 0;<br><span class="kw">for</span> (<span class="kw">const</span> s <span class="kw">of</span> specimens) {<br>  <span class="kw">if</span> (s.salle === salle) {<br>    total = total + s.valeur;<br>    n++;<br>  }<br>}</div>
<p>Pour une <b>moyenne</b>, on divise par le nombre d'objets <b>gardés</b>, <code>n</code>, et pas par <code>specimens.length</code>, qui compte toute la collection.</p>
<p>Et si <code>n</code> vaut 0 ? JavaScript ne s'arrête pas : <code>0 / 0</code> vaut <code>NaN</code> (« pas un nombre »), et c'est « NaN » qui s'affiche. On teste donc d'abord :</p>
<div class="rule"><span class="kw">if</span> (n === 0) {<br>  <span class="fn">console.log</span>("Aucun");<br>} <span class="kw">else</span> {<br>  <span class="fn">console.log</span>((total / n).toFixed(1));<br>}</div>`,
        example: `let total = 0;
let n = 0;
for (const s of specimens) {
  if (s.salle === salle) {
    total = total + s.valeur;
    n++;
  }
}
if (n === 0) {
  console.log("Aucun");
} else {
  console.log((total / n).toFixed(1));
}`,
        vars: { specimens: [{ salle: 'R1', valeur: 800 }, { salle: 'R3', valeur: 2500 }, { salle: 'R1', valeur: 450 }], salle: 'R1' },
        tryit: 'Divise par specimens.length au lieu de n : la moyenne baisse, parce que le spécimen de R3 est compté. Puis écris salle = "R5"; en première ligne et enlève le if : NaN s\'affiche.'
      }
    },
    steps: {
      predire: { before: 'filtre', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: `for (const e of eleves) {
  if (e.note >= 10) {
    console.log(e.nom);
  }
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 10 }, { nom: 'Zoé', note: 8 }] }, options: ['Léa\nInès', 'Léa', 'Tom\nZoé', 'Léa\nTom\nInès\nZoé'], hints: ['Regarde la note de chaque objet : >= 10 garde aussi la note 10.'] },
      suivre: { kind: 'trace', ask: 'Seuls les spécimens de la salle R1 comptent. Remplis n et total à la fin de chaque tour de la boucle, après le if.', code: `let n = 0;
let total = 0;
for (const s of specimens) {
  if (s.salle === "R1") {
    n++;
    total = total + s.valeur;
  }
}`, vars: { specimens: [{ salle: 'R1', valeur: 800 }, { salle: 'R3', valeur: 2500 }, { salle: 'R1', valeur: 450 }, { salle: 'R2', valeur: 1200 }] }, after: 7, watch: ['n', 'total'], hints: ['Quand la salle n\'est pas R1, rien ne change : n et total gardent leur valeur.'] },
      viser: { kind: 'aimw', ask: 'Écris l\'accès à la case allumée (par exemple specimens[0].nom).', var: 'specimens', vars: { specimens: [{ nom: 'Trilobite', valeur: 800 }, { nom: 'Loup gris', valeur: 2500 }, { nom: 'Ammonite', valeur: 450 }] }, target: '[1].valeur', hints: ['D\'abord le numéro de l\'objet entre crochets (à partir de 0), puis un point et le nom de la propriété.'] },
      comprendre: {},
      completer: { before: 'somme', kind: 'complete', ask: 'Affiche la valeur totale des spécimens de la salle salle.', template: `let total = 0;
for (const s of specimens) {
  if ([[]] === salle) {
    total = [[]] + [[]];
  }
}
console.log(total);`, fill: ['s.salle', 'total', 's.valeur'], words: ['s.salle', 's', 'total', 's.valeur', 'specimens.salle', 'salle'], ref: `let total = 0;
for (const s of specimens) {
  if (s.salle === salle) {
    total = total + s.valeur;
  }
}
console.log(total);`, vars: { specimens: [{ salle: 'R1', valeur: 800 }, { salle: 'R3', valeur: 2500 }, { salle: 'R1', valeur: 450 }, { salle: 'R2', valeur: 1200 }], salle: 'R1' }, hidden: [{ vars: { salle: 'R4' }, label: 'salle = "R4" (aucun spécimen)' }, { vars: { salle: 'R2' } }], hints: ['On compare la propriété salle de l\'objet, et on ajoute sa propriété valeur au total.', 'if (s.salle === salle) {\n  total = total + s.…;\n}'] },
      reparer: { kind: 'repair', ask: 'Ce programme doit afficher la moyenne des notes des élèves qui n\'ont aucune absence, avec une décimale. S\'il n\'y en a aucun, il doit afficher « Aucun ». La moyenne est trop basse : répare-le.', starter: `let total = 0;
let n = 0;
for (const e of eleves) {
  if (e.absences === 0) {
    total = total + e.note;
    n++;
  }
}
console.log((total / eleves.length).toFixed(1));`, ref: `let total = 0;
let n = 0;
for (const e of eleves) {
  if (e.absences === 0) {
    total = total + e.note;
    n++;
  }
}
if (n === 0) {
  console.log("Aucun");
} else {
  console.log((total / n).toFixed(1));
}`, vars: { eleves: [{ note: 14, absences: 0 }, { note: 9, absences: 3 }, { note: 16, absences: 0 }, { note: 11, absences: 1 }] }, hidden: [{ vars: { eleves: [{ note: 12, absences: 2 }, { note: 8, absences: 1 }] }, label: 'aucun élève sans absence' }, { vars: { eleves: [{ note: 13, absences: 0 }] }, label: 'un seul élève' }], traps: [`let total = 0;
let n = 0;
for (const e of eleves) {
  if (e.absences === 0) {
    total = total + e.note;
    n++;
  }
}
console.log((total / n).toFixed(1));`], ir: [{ re: /\/\s*eleves\.length/, text: '<code>eleves.length</code> compte toute la classe, absents compris. On divise par le nombre d\'élèves gardés : <code>n</code>.' }, { out: function (o) { return /NaN/.test(o); }, text: 'Quand aucun élève n\'est gardé, <code>total / n</code> calcule <code>0 / 0</code>, qui vaut <code>NaN</code>. Teste <code>n === 0</code> avant de diviser.' }], hints: ['Divise par le nombre d\'élèves gardés, et teste d\'abord s\'il vaut 0.', 'if (n === 0) {\n  console.log("Aucun");\n} else {\n  console.log((total / n).toFixed(1));\n}'] },
      ecrire1: { kind: 'write', ask: 'Affiche le nom des spécimens entrés au muséum avant l\'année annee (strictement), un par ligne. S\'il n\'y en a aucun, affiche « Aucun ».', ref: `let n = 0;
for (const s of specimens) {
  if (s.annee < annee) {
    console.log(s.nom);
    n++;
  }
}
if (n === 0) {
  console.log("Aucun");
}`, vars: { specimens: [{ nom: 'Trilobite', annee: 1911 }, { nom: 'Loup gris', annee: 1954 }, { nom: 'Ammonite', annee: 1898 }, { nom: 'Aigle royal', annee: 1987 }], annee: 1950 }, hidden: [{ vars: { annee: 1954 }, label: 'annee = 1954 (le loup est entré cette année-là)' }, { vars: { annee: 1800 }, label: 'annee = 1800 (aucun spécimen)' }], traps: [`for (const s of specimens) {
  if (s.annee <= annee) {
    console.log(s.nom);
  }
}`, `for (const s of specimens) {
  if (s.annee < annee) {
    console.log(s.nom);
  }
}`], ir: [{ re: /<=\s*annee/, text: '« Avant 1954 » ne garde pas 1954 : c\'est <code>&lt;</code>, pas <code>&lt;=</code>.' }], hints: ['Un if sur la propriété annee, et un compteur pour savoir après la boucle si rien n\'a été affiché.', 'let n = 0;\nfor (const s of specimens) {\n  if (s.annee < annee) { … }\n}\nif (n === 0) { console.log("Aucun"); }'] },
      ecrire2: { kind: 'write', ask: 'Affiche la valeur totale des spécimens de la salle salle qui valent au moins 1000 €.', ref: `let total = 0;
for (const s of specimens) {
  if (s.salle === salle && s.valeur >= 1000) {
    total = total + s.valeur;
  }
}
console.log(total);`, vars: { specimens: [{ salle: 'R1', valeur: 800 }, { salle: 'R1', valeur: 2500 }, { salle: 'R2', valeur: 1200 }, { salle: 'R1', valeur: 1500 }], salle: 'R1' }, hidden: [{ vars: { specimens: [{ salle: 'R1', valeur: 1000 }, { salle: 'R1', valeur: 999 }, { salle: 'R2', valeur: 5000 }] }, label: 'un spécimen à 1000 € pile' }, { vars: { salle: 'R2' } }], traps: [`let total = 0;
for (const s of specimens) {
  if (s.salle === salle && s.valeur > 1000) {
    total = total + s.valeur;
  }
}
console.log(total);`], ir: [{ re: />\s*1000/, text: '« Au moins 1000 » garde 1000 : c\'est <code>&gt;=</code>.' }, { re: /\|\|/, text: 'Les deux conditions doivent être vraies en même temps : <code>&amp;&amp;</code>.' }], hints: ['Deux conditions sur le même objet, reliées par &&.', 'let total = 0;\nfor (const s of specimens) {\n  if (s.salle === salle && s.valeur >= 1000) { … }\n}\nconsole.log(total);'] },
      ecrire3: { kind: 'write', ask: 'Affiche le nom des élèves qui ont au moins 3 absences, un par ligne, puis une dernière ligne « 2 élève(s) » avec leur nombre.', ref: `let n = 0;
for (const e of eleves) {
  if (e.absences >= 3) {
    console.log(e.nom);
    n++;
  }
}
console.log(\`\${n} élève(s)\`);`, vars: { eleves: [{ nom: 'Léa', absences: 1 }, { nom: 'Tom', absences: 5 }, { nom: 'Inès', absences: 2 }, { nom: 'Zoé', absences: 4 }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', absences: 3 }, { nom: 'Nora', absences: 0 }] }, label: 'Hugo a 3 absences pile' }, { vars: { eleves: [{ nom: 'Sami', absences: 0 }] }, label: 'personne' }], traps: [`let n = 0;
for (const e of eleves) {
  if (e.absences > 3) {
    console.log(e.nom);
    n++;
  }
}
console.log(\`\${n} élève(s)\`);`], ir: [{ re: /eleves\.length/, text: '<code>eleves.length</code> compte toute la classe. Compte toi-même les élèves gardés, dans le if.' }], hints: ['Un compteur augmenté dans le if, affiché après la boucle.', 'let n = 0;\nfor (const e of eleves) {\n  if (e.absences >= 3) { …; n++; }\n}\nconsole.log(`${n} élève(s)`);'] },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  /* ——— N39 · the best, the worst ——— */
  C.level({
    id: 'N39', chapter: 5, num: 39, title: 'Le meilleur, le pire', summary: 'garder l\'objet entier · ou son indice · ex æquo', notions: ['meilleur'],
    lessons: {
      garderobjet: {
        title: 'Garder l\'objet entier',
        html: `<p>Au chapitre 3, on cherchait le plus grand nombre. Avec des objets, on veut savoir <b>qui</b> : le nom de l'élève qui a la meilleure note, le spécimen le plus précieux. Si on ne garde que la note, le nom est perdu.</p>
<p>La méthode : garder <b>l'objet entier</b> du meilleur, en partant du <b>premier objet</b> du tableau.</p>
<div class="rule"><span class="kw">let</span> meilleur = eleves[0];        <span class="c">// un vrai objet pour commencer</span><br><span class="kw">for</span> (<span class="kw">const</span> e <span class="kw">of</span> eleves) {<br>  <span class="kw">if</span> (e.note > meilleur.note) {<br>    meilleur = e;                <span class="c">// tout l'objet</span><br>  }<br>}<br><span class="fn">console.log</span>(\`\${meilleur.nom} : \${meilleur.note}\`);</div>
<ul><li>On <b>compare les notes</b> (<code>e.note > meilleur.note</code>), mais on <b>garde tout l'objet</b> (<code>meilleur = e</code>). Après la boucle, on a le nom ET la note. Rien n'est recopié : <code>meilleur</code> désigne le même objet que la case du tableau.</li><li>On part de <code>eleves[0]</code>, jamais d'un faux objet avec 0 : si on cherche le plus petit, ou si toutes les valeurs valent 0, le faux objet gagnerait.</li><li>Si le tableau est vide, <code>eleves[0]</code> vaut <code>undefined</code>, et <code>meilleur.nom</code> arrête le programme : on teste <code>eleves.length === 0</code> d'abord.</li></ul>`,
        example: `const eleves = [
  { nom: "Léa", note: 12 },
  { nom: "Tom", note: 16 },
  { nom: "Inès", note: 9 }
];
let meilleur = eleves[0];
for (const e of eleves) {
  if (e.note > meilleur.note) {
    meilleur = e;
  }
}
console.log(\`\${meilleur.nom} : \${meilleur.note}\`);`,
        tryit: 'Cherche le pire : remplace > par &lt; et renomme meilleur en pire.'
      },
      indice: {
        title: 'Garder l\'indice, et les ex æquo',
        html: `<p>Au lieu de l'objet, on peut garder son <b>numéro</b> dans le tableau : <code>iMax</code>. On compare alors <code>eleves[i].note</code> à <code>eleves[iMax].note</code>.</p>
<div class="rule"><span class="kw">let</span> iMax = 0;<br><span class="kw">for</span> (<span class="kw">let</span> i = 1; i &lt; eleves.length; i++) {<br>  <span class="kw">if</span> (eleves[i].note > eleves[iMax].note) {<br>    iMax = i;<br>  }<br>}<br><span class="fn">console.log</span>(eleves[iMax].nom);</div>
<p><b>Les ex æquo</b> : avec <code>></code>, un élève qui a <b>la même</b> note que le meilleur ne le remplace pas : c'est donc <b>le premier</b> du tableau qui reste. Avec <code>>=</code>, c'est le dernier. Lis bien la consigne.</p>
<p>Pour afficher <b>tous</b> les ex æquo, il faut deux boucles : la première trouve la meilleure note, la seconde affiche chaque élève qui a cette note.</p>`,
        example: `const eleves = [
  { nom: "Léa", note: 12 },
  { nom: "Tom", note: 16 },
  { nom: "Zoé", note: 16 }
];
let iMax = 0;
for (let i = 1; i < eleves.length; i++) {
  if (eleves[i].note > eleves[iMax].note) {
    iMax = i;
  }
}
console.log(eleves[iMax].nom);`,
        tryit: 'Remplace > par >= : c\'est Zoé qui l\'emporte.'
      }
    },
    steps: {
      predire: { before: 'garderobjet', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: `let meilleur = eleves[0];
for (const e of eleves) {
  if (e.note > meilleur.note) {
    meilleur = e;
  }
}
console.log(meilleur.nom);`, vars: { eleves: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }] }, options: ['Tom', '16', 'Inès', 'Léa'], hints: ['meilleur garde tout l\'objet du meilleur ; à la fin, on affiche sa propriété nom.'] },
      suivre: { before: 'indice', kind: 'trace', ask: 'Remplis i et iMax à la fin de chaque tour de la boucle for, après le if. Attention à Zoé, qui a la même note que Tom.', code: `let iMax = 0;
for (let i = 1; i < eleves.length; i++) {
  if (eleves[i].note > eleves[iMax].note) {
    iMax = i;
  }
}
console.log(eleves[iMax].nom);`, vars: { eleves: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }, { nom: 'Zoé', note: 16 }] }, after: 5, watch: ['i', 'iMax'], hints: ['16 > 16 est faux : Zoé ne remplace pas Tom.'] },
      viser: { kind: 'aim', ask: 'iMax vaut 2. Touche la case eleves[iMax].nom.', var: 'eleves', vars: { eleves: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }, { nom: 'Zoé', note: 11 }] }, target: '[2].nom', hints: ['eleves[iMax] est l\'objet numéro 2, le troisième ; dans cet objet, la propriété nom.'] },
      comprendre: {},
      completer: { kind: 'complete', ask: 'Affiche le nom de l\'élève qui a la moins bonne note (le premier du tableau en cas d\'égalité).', template: `let pire = [[]];
for (const e of eleves) {
  if (e.note [[]] pire.note) {
    pire = [[]];
  }
}
console.log(pire.nom);`, fill: ['eleves[0]', '<', 'e'], words: ['eleves[0]', '0', '<', '>', 'e', 'e.note', 'eleves'], ref: `let pire = eleves[0];
for (const e of eleves) {
  if (e.note < pire.note) {
    pire = e;
  }
}
console.log(pire.nom);`, vars: { eleves: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }, { nom: 'Zoé', note: 11 }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', note: 15 }] }, label: 'un seul élève' }, { vars: { eleves: [{ nom: 'Nora', note: 8 }, { nom: 'Sami', note: 13 }, { nom: 'Jade', note: 8 }] }, label: 'deux élèves ex æquo' }], hints: ['On part du premier objet, on garde tout l\'objet d\'un élève qui fait moins bien.', 'let pire = eleves[0];\n… if (e.note < pire.note) { pire = e; }'] },
      reparer: { kind: 'repair', ask: 'Ce programme doit afficher le nom de l\'élève qui a la meilleure note (le premier du tableau en cas d\'égalité). Il affiche une note : répare-le.', starter: `let max = 0;
for (const e of eleves) {
  if (e.note > max) {
    max = e.note;
  }
}
console.log(max);`, ref: `let meilleur = eleves[0];
for (const e of eleves) {
  if (e.note > meilleur.note) {
    meilleur = e;
  }
}
console.log(meilleur.nom);`, vars: { eleves: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }] }, hidden: [{ vars: { eleves: [{ nom: 'Nora', note: 15 }, { nom: 'Sami', note: 18 }, { nom: 'Jade', note: 18 }] }, label: 'Sami et Jade ex æquo' }, { vars: { eleves: [{ nom: 'Hugo', note: 7 }] }, label: 'un seul élève' }], traps: [`let meilleur = eleves[0];
for (const e of eleves) {
  if (e.note >= meilleur.note) {
    meilleur = e;
  }
}
console.log(meilleur.nom);`], ir: [{ re: /\bmax\s*=\s*e\.note/, text: 'En gardant seulement la note, tu perds le nom. Garde tout l\'objet : <code>meilleur = e;</code>' }, { re: />=\s*meilleur/, text: 'Avec <code>&gt;=</code>, un ex æquo remplace le premier. La consigne demande le premier : <code>&gt;</code>.' }], hints: ['Garde l\'objet entier du meilleur, en partant de eleves[0], et compare les notes.', 'let meilleur = eleves[0];\nfor (const e of eleves) {\n  if (e.note > meilleur.note) { meilleur = e; }\n}\nconsole.log(meilleur.…);'] },
      ecrire1: { kind: 'write', ask: 'Affiche le spécimen le plus précieux sous la forme « Mammouth : 12000 € » (le premier en cas d\'égalité). Si la collection est vide, affiche « Aucun spécimen ».', ref: `if (specimens.length === 0) {
  console.log("Aucun spécimen");
} else {
  let best = specimens[0];
  for (const s of specimens) {
    if (s.valeur > best.valeur) {
      best = s;
    }
  }
  console.log(\`\${best.nom} : \${best.valeur} €\`);
}`, vars: { specimens: [{ nom: 'Trilobite', valeur: 800 }, { nom: 'Mammouth', valeur: 12000 }, { nom: 'Ammonite', valeur: 450 }, { nom: 'Aigle royal', valeur: 1200 }] }, hidden: [{ vars: { specimens: [] }, label: 'une collection vide' }, { vars: { specimens: [{ nom: 'Lynx', valeur: 3000 }, { nom: 'Quartz', valeur: 150 }, { nom: 'Dodo', valeur: 3000 }] }, label: 'deux spécimens ex æquo' }], traps: [`let best = specimens[0];
for (const s of specimens) {
  if (s.valeur > best.valeur) {
    best = s;
  }
}
console.log(\`\${best.nom} : \${best.valeur} €\`);`, `if (specimens.length === 0) {
  console.log("Aucun spécimen");
} else {
  let best = specimens[0];
  for (const s of specimens) {
    if (s.valeur >= best.valeur) {
      best = s;
    }
  }
  console.log(\`\${best.nom} : \${best.valeur} €\`);
}`], hints: ['D\'abord le cas du tableau vide ; sinon, l\'objet entier du meilleur, en partant du premier.', 'if (specimens.length === 0) {\n  console.log("Aucun spécimen");\n} else {\n  let best = specimens[0];\n  …\n}'] },
      ecrire2: { kind: 'write', ask: 'Affiche le nom du spécimen le plus ancien, celui qui a la plus petite année d\'entrée (le premier en cas d\'égalité).', ref: `let vieux = specimens[0];
for (const s of specimens) {
  if (s.annee < vieux.annee) {
    vieux = s;
  }
}
console.log(vieux.nom);`, vars: { specimens: [{ nom: 'Trilobite', annee: 1911 }, { nom: 'Loup gris', annee: 1954 }, { nom: 'Ammonite', annee: 1898 }, { nom: 'Aigle royal', annee: 1987 }] }, hidden: [{ vars: { specimens: [{ nom: 'Lynx', annee: 2003 }, { nom: 'Dodo', annee: 1880 }, { nom: 'Quartz', annee: 1880 }] }, label: 'deux spécimens entrés la même année' }, { vars: { specimens: [{ nom: 'Opale', annee: 1975 }] }, label: 'un seul spécimen' }], traps: [`let vieux = specimens[0];
for (const s of specimens) {
  if (s.annee <= vieux.annee) {
    vieux = s;
  }
}
console.log(vieux.nom);`], ir: [{ re: /=\s*\{\s*nom\s*:\s*""/, text: 'Un faux objet de départ fausse le résultat : pars du premier vrai objet, <code>specimens[0]</code>.' }], hints: ['Le plus ancien a la plus petite année : on garde l\'objet quand on trouve une année plus petite.', 'let vieux = specimens[0];\nfor (const s of specimens) {\n  if (s.annee < vieux.annee) { … }\n}\nconsole.log(vieux.nom);'] },
      ecrire3: { kind: 'write', ask: 'Affiche le nom de tous les élèves qui ont la meilleure note de la classe (s\'il y a des ex æquo, tous), un par ligne.', ref: `let max = eleves[0].note;
for (const e of eleves) {
  if (e.note > max) {
    max = e.note;
  }
}
for (const e of eleves) {
  if (e.note === max) {
    console.log(e.nom);
  }
}`, vars: { eleves: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }] }, hidden: [{ vars: { eleves: [{ nom: 'Nora', note: 15 }, { nom: 'Sami', note: 18 }, { nom: 'Jade', note: 18 }, { nom: 'Paul', note: 18 }] }, label: 'trois élèves ex æquo' }, { vars: { eleves: [{ nom: 'Hugo', note: 0 }] }, label: 'un seul élève, qui a 0' }], traps: [`let meilleur = eleves[0];
for (const e of eleves) {
  if (e.note > meilleur.note) {
    meilleur = e;
  }
}
console.log(meilleur.nom);`], hints: ['Deux boucles : la première trouve la meilleure note, la seconde affiche chaque élève qui a exactement cette note.', 'let max = eleves[0].note;\nfor … { if (e.note > max) { … } }\nfor (const e of eleves) {\n  if (e.note === max) { console.log(…); }\n}'] },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  C.mastery({
    id: 'M16', chapter: 5, title: 'Tableaux d\'objets', covers: ['N37', 'N38', 'N39'], draw: 3,
    pool: [
      { ask: 'Affiche chaque élève sous la forme « Léa : 14 », un par ligne.', ref: `for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', note: 20 }] }, label: 'un seul élève' }, { vars: { eleves: [{ nom: 'Nora', note: 8 }, { nom: 'Sami', note: 12 }, { nom: 'Jade', note: 15 }, { nom: 'Paul', note: 10 }, { nom: 'Emma', note: 13 }] }, label: 'cinq élèves' }], traps: [`for (let i = 0; i < 3; i++) {
  console.log(\`\${eleves[i].nom} : \${eleves[i].note}\`);
}`], hints: ['for…of donne chaque objet ; affiche ses propriétés nom et note.', 'for (const e of eleves) {\n  console.log(`${e.nom} : ${…}`);\n}'] },
      { ask: 'Affiche la note de l\'élève numéro i.', ref: 'console.log(eleves[i].note);', vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }, { nom: 'Zoé', note: 11 }], i: 2 }, hidden: [{ vars: { i: 0 } }, { vars: { i: 3 } }], traps: ['console.log(eleves[2].note);'], hints: ['Le numéro de l\'objet est i, la propriété est note.', 'console.log(eleves[i].…);'] },
      { ask: 'Affiche le nom des élèves qui ont la moyenne (au moins 10), un par ligne.', ref: `for (const e of eleves) {
  if (e.note >= 10) {
    console.log(e.nom);
  }
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 12 }, { nom: 'Zoé', note: 8 }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', note: 10 }, { nom: 'Nora', note: 9 }] }, label: 'Hugo a 10 pile' }, { vars: { eleves: [] }, label: 'une classe vide' }], traps: [`for (const e of eleves) {
  if (e.note > 10) {
    console.log(e.nom);
  }
}`], hints: ['Un if sur la propriété note de chaque objet.', 'for (const e of eleves) {\n  if (e.note >= 10) { … }\n}'] },
      { ask: 'Affiche la valeur moyenne des spécimens de la salle salle, arrondie à l\'euro (Math.round). S\'il n\'y en a aucun, affiche « Aucun ».', ref: `let total = 0;
let n = 0;
for (const s of specimens) {
  if (s.salle === salle) {
    total = total + s.valeur;
    n++;
  }
}
if (n === 0) {
  console.log("Aucun");
} else {
  console.log(Math.round(total / n));
}`, vars: { specimens: [{ salle: 'R1', valeur: 800 }, { salle: 'R2', valeur: 1200 }, { salle: 'R1', valeur: 450 }, { salle: 'R1', valeur: 1000 }], salle: 'R1' }, hidden: [{ vars: { salle: 'R5' }, label: 'salle = "R5" (aucun spécimen)' }, { vars: { salle: 'R2' } }], traps: [`let total = 0;
let n = 0;
for (const s of specimens) {
  if (s.salle === salle) {
    total = total + s.valeur;
    n++;
  }
}
console.log(Math.round(total / n));`], hints: ['Un total et un compteur pour les objets gardés ; on teste n === 0 avant de diviser (sinon : NaN).', '… if (n === 0) {\n  console.log("Aucun");\n} else {\n  console.log(Math.round(total / n));\n}'] },
      { ask: 'Affiche le nombre d\'élèves qui ont au moins seuil absences.', ref: `let n = 0;
for (const e of eleves) {
  if (e.absences >= seuil) {
    n++;
  }
}
console.log(n);`, vars: { eleves: [{ nom: 'Léa', absences: 1 }, { nom: 'Tom', absences: 5 }, { nom: 'Inès', absences: 2 }, { nom: 'Zoé', absences: 4 }], seuil: 3 }, hidden: [{ vars: { seuil: 4 }, label: 'seuil = 4 (Zoé a 4 absences pile)' }, { vars: { seuil: 6 } }], traps: [`let n = 0;
for (const e of eleves) {
  if (e.absences > seuil) {
    n++;
  }
}
console.log(n);`], hints: ['Un compteur, un if sur la propriété absences.', 'let n = 0;\nfor (const e of eleves) {\n  if (e.absences >= seuil) { n++; }\n}\nconsole.log(n);'] },
      { ask: 'Affiche le nom de l\'élève qui a la meilleure note (le premier du tableau en cas d\'égalité).', ref: `let best = eleves[0];
for (const e of eleves) {
  if (e.note > best.note) {
    best = e;
  }
}
console.log(best.nom);`, vars: { eleves: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }] }, hidden: [{ vars: { eleves: [{ nom: 'Nora', note: 18 }, { nom: 'Sami', note: 11 }, { nom: 'Jade', note: 18 }] }, label: 'Nora et Jade ex æquo' }, { vars: { eleves: [{ nom: 'Hugo', note: 5 }] }, label: 'un seul élève' }], traps: [`let best = eleves[0];
for (const e of eleves) {
  if (e.note >= best.note) {
    best = e;
  }
}
console.log(best.nom);`], hints: ['Garde l\'objet entier du meilleur, en partant du premier.', 'let best = eleves[0];\nfor (const e of eleves) {\n  if (e.note > best.note) { best = e; }\n}\nconsole.log(best.nom);'] },
      { ask: 'Affiche le nom du spécimen le moins précieux (le premier en cas d\'égalité).', ref: `let min = specimens[0];
for (const s of specimens) {
  if (s.valeur < min.valeur) {
    min = s;
  }
}
console.log(min.nom);`, vars: { specimens: [{ nom: 'Trilobite', valeur: 800 }, { nom: 'Loup gris', valeur: 2500 }, { nom: 'Ammonite', valeur: 450 }] }, hidden: [{ vars: { specimens: [{ nom: 'Quartz', valeur: 150 }, { nom: 'Lynx', valeur: 3000 }, { nom: 'Opale', valeur: 150 }] }, label: 'deux spécimens ex æquo' }, { vars: { specimens: [{ nom: 'Dodo', valeur: 9000 }] }, label: 'un seul spécimen' }], traps: [`let min = specimens[0];
for (const s of specimens) {
  if (s.valeur <= min.valeur) {
    min = s;
  }
}
console.log(min.nom);`], hints: ['Comme pour le meilleur, avec &lt; : on part du premier objet.', 'let min = specimens[0];\nfor (const s of specimens) {\n  if (s.valeur < min.valeur) { min = s; }\n}\nconsole.log(min.nom);'] },
      { ask: 'Affiche la moyenne de la classe avec une décimale. Si la classe est vide, affiche « Aucun élève ».', ref: `if (eleves.length === 0) {
  console.log("Aucun élève");
} else {
  let total = 0;
  for (const e of eleves) {
    total = total + e.note;
  }
  console.log((total / eleves.length).toFixed(1));
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, hidden: [{ vars: { eleves: [] }, label: 'une classe vide' }, { vars: { eleves: [{ nom: 'Hugo', note: 11 }, { nom: 'Nora', note: 12 }] } }], traps: [`let total = 0;
for (const e of eleves) {
  total = total + e.note;
}
console.log((total / eleves.length).toFixed(1));`], hints: ['Le total des propriétés note, divisé par le nombre d\'élèves ; la classe vide d\'abord.', 'if (eleves.length === 0) {\n  console.log("Aucun élève");\n} else {\n  …\n}'] },
      { ask: 'Affiche le nom des élèves qui ont strictement plus que la moyenne de la classe, un par ligne.', ref: `let total = 0;
for (const e of eleves) {
  total = total + e.note;
}
const moyenne = total / eleves.length;
for (const e of eleves) {
  if (e.note > moyenne) {
    console.log(e.nom);
  }
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 8 }, { nom: 'Inès', note: 11 }, { nom: 'Zoé', note: 7 }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', note: 15 }, { nom: 'Nora', note: 12 }, { nom: 'Sami', note: 12 }] }, label: 'une classe qui a 13 de moyenne' }, { vars: { eleves: [{ nom: 'Jade', note: 9 }, { nom: 'Paul', note: 5 }] }, label: 'une classe qui a 7 de moyenne' }], traps: [`for (const e of eleves) {
  if (e.note > 10) {
    console.log(e.nom);
  }
}`], hints: ['Deux boucles : la première calcule la moyenne, la seconde compare chaque note à cette moyenne.', 'let total = 0;\nfor … \nconst moyenne = total / eleves.length;\nfor (const e of eleves) {\n  if (e.note > moyenne) { … }\n}'] },
      { ask: 'Affiche le dernier de la classe sous la forme « Tom : 9 » (la plus petite note, le premier en cas d\'égalité). Si la classe est vide, affiche « Aucun élève ».', ref: `if (eleves.length === 0) {
  console.log("Aucun élève");
} else {
  let pire = eleves[0];
  for (const e of eleves) {
    if (e.note < pire.note) {
      pire = e;
    }
  }
  console.log(\`\${pire.nom} : \${pire.note}\`);
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, hidden: [{ vars: { eleves: [] }, label: 'une classe vide' }, { vars: { eleves: [{ nom: 'Hugo', note: 6 }, { nom: 'Nora', note: 6 }] }, label: 'deux élèves ex æquo' }], traps: [`let pire = eleves[0];
for (const e of eleves) {
  if (e.note < pire.note) {
    pire = e;
  }
}
console.log(\`\${pire.nom} : \${pire.note}\`);`], hints: ['La classe vide d\'abord ; sinon, l\'objet entier du pire, en partant du premier.', 'if (eleves.length === 0) {\n  console.log("Aucun élève");\n} else {\n  let pire = eleves[0];\n  …\n}'] }
    ]
  });

  C.flash({
    id: 'E14', chapter: 5, title: 'Tableaux d\'objets', covers: ['N37', 'N38', 'N39'],
    pool: [
      { code: 'console.log(e[1].nom);', vars: { e: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }] }, options: ['Tom', 'Léa', '9', '14'] },
      { code: 'console.log(e[0].note + e[1].note);', vars: { e: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }] }, options: ['23', '14', '149', '9'] },
      { code: 'console.log("Premier : " + e[0]);', vars: { e: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }] }, options: ['Premier : [object Object]', 'Premier : Léa', 'Premier : { nom: \'Léa\', note: 14 }', 'Premier : undefined'] },
      { code: 'console.log(e[0].length);', vars: { e: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, options: ['undefined', '2', '3', '1'] },
      { code: 'console.log(e[e.length - 1].nom);', vars: { e: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, options: ['Inès', 'Tom', 'Léa', '17'] },
      { code: `for (const x of e) {
  if (x.note >= 10) {
    console.log(x.nom);
  }
}`, vars: { e: [{ nom: 'Léa', note: 10 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, options: ['Léa\nInès', 'Inès', 'Tom', 'Léa\nTom\nInès'] },
      { code: `let n = 0;
for (const x of e) {
  if (x.abs === 0) {
    n++;
  }
}
console.log(n);`, vars: { e: [{ nom: 'Léa', abs: 0 }, { nom: 'Tom', abs: 2 }, { nom: 'Inès', abs: 0 }] }, options: ['2', '1', '3', '0'] },
      { code: `let t = 0;
for (const x of e) {
  t = t + x.note;
}
console.log(t / e.length);`, vars: { e: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 8 }, { nom: 'Inès', note: 17 }] }, options: ['13', '39', '3', '14'] },
      { code: `let m = e[0];
for (const x of e) {
  if (x.note > m.note) {
    m = x;
  }
}
console.log(m.nom);`, vars: { e: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Zoé', note: 16 }] }, options: ['Tom', 'Zoé', 'Léa', '16'] },
      { code: `let m = e[0];
for (const x of e) {
  if (x.note >= m.note) {
    m = x;
  }
}
console.log(m.nom);`, vars: { e: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Zoé', note: 16 }] }, options: ['Zoé', 'Tom', 'Léa', '16'] },
      { code: `let max = 0;
for (const x of e) {
  if (x.note > max) {
    max = x.note;
  }
}
console.log(max);`, vars: { e: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }] }, options: ['16', 'Tom', '1', '12'] },
      { code: `let k = 0;
for (let i = 1; i < e.length; i++) {
  if (e[i].note < e[k].note) {
    k = i;
  }
}
console.log(k);`, vars: { e: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }] }, options: ['2', '3', 'Inès', '9'] },
      { code: `for (const i in e) {
  console.log(i + 1);
}`, vars: { e: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }] }, options: ['01\n11', '1\n2', '0\n1', 'Léa1\nTom1'] },
      { code: `let t = 0;
for (const x of s) {
  if (x.salle === "R1") {
    t = t + x.valeur;
  }
}
console.log(t);`, vars: { s: [{ salle: 'R1', valeur: 800 }, { salle: 'R2', valeur: 1200 }, { salle: 'R1', valeur: 450 }] }, options: ['1250', '2450', '800', '450'] }
    ]
  });

  /* ——— N40 · an array inside an object ——— */
  C.level({
    id: 'N40', chapter: 5, num: 40, title: 'Un tableau dans un objet', summary: 'classe[1].notes[2] · e.notes.length · moyenne de chaque élève', notions: ['cletableau'],
    lessons: {
      tableaudansobjet: {
        title: 'Un tableau dans un objet',
        html: `<p>Une propriété d'un objet peut contenir un <b>tableau</b>. Par exemple, toutes les notes d'un élève :</p>
<div class="rule"><span class="kw">const</span> eleve = { nom: "Léa", notes: [12, 15, 9] };</div>
<ul><li><code>eleve.notes</code> est le tableau <code>[12, 15, 9]</code> ;</li><li><code>eleve.notes[1]</code> est la case 1 de ce tableau : 15 ;</li><li><code>eleve.notes.length</code> est le nombre de notes : 3 ;</li><li><code>for (const n of eleve.notes)</code> parcourt les notes une par une.</li></ul>
<p>Pour une classe entière, on arrive à <b>trois étages</b> :</p>
<div class="rule"><span class="kw">const</span> classe = [<br>  { nom: "Léa", notes: [12, 15, 9] },<br>  { nom: "Tom", notes: [8, 14] }<br>];<br><span class="fn">console.log</span>(classe[1].notes[0]);   <span class="c">// 8</span></div>
<p>Lis-les de gauche à droite, un étage à la fois, comme on ouvre des boîtes rangées les unes dans les autres : <code>classe[1]</code> l'objet de Tom → <code>.notes</code> son tableau de notes → <code>[0]</code> la première de ces notes.</p>
<p>Attention : le tableau peut être <b>vide</b> (un élève qui n'a encore aucune note). Alors <code>eleve.notes[0]</code> vaut <code>undefined</code>, et <code>eleve.notes.length</code> vaut 0.</p>`,
        example: `const classe = [
  { nom: "Léa", notes: [12, 15, 9] },
  { nom: "Tom", notes: [8, 14] }
];
console.log(classe[1].notes[0]);
console.log(classe[0].notes.length);
console.log(classe[0].notes.join(" "));`,
        tryit: 'Affiche la dernière note de Léa. Puis écris console.log("Notes : " + classe[1].notes); : collé à un texte, le tableau perd ses crochets.'
      },
      moyenneeleve: {
        title: 'La moyenne de chaque élève',
        html: `<p>Pour calculer la moyenne de <b>chaque</b> élève, on parcourt la classe, et pour chaque élève on parcourt <b>ses</b> notes : deux boucles, comme pour une grille.</p>
<div class="rule"><span class="kw">for</span> (<span class="kw">const</span> e <span class="kw">of</span> classe) {<br>  <span class="kw">if</span> (e.notes.length === 0) {<br>    <span class="fn">console.log</span>(\`\${e.nom} : pas de note\`);<br>  } <span class="kw">else</span> {<br>    <span class="kw">let</span> total = 0;              <span class="c">// remis à 0 pour CHAQUE élève</span><br>    <span class="kw">for</span> (<span class="kw">const</span> n <span class="kw">of</span> e.notes) {<br>      total = total + n;<br>    }<br>    <span class="fn">console.log</span>(\`\${e.nom} : \${(total / e.notes.length).toFixed(1)}\`);<br>  }<br>}</div>
<ul><li>Le total d'un élève repart de 0 <b>dans</b> la boucle des élèves : sinon Tom hérite des notes de Léa.</li><li>On divise par <code>e.notes.length</code>, le nombre de notes <b>de cet élève</b>. Ni <code>classe.length</code> (le nombre d'élèves), ni <code>e.length</code> : un objet n'a pas de <code>length</code>, il vaut <code>undefined</code>, et le calcul donne <code>NaN</code>.</li><li>Un élève sans note : <code>0 / 0</code> donne <code>NaN</code>, on le teste d'abord.</li></ul>
<p><code>Math.max(...e.notes)</code> (chapitre 4) donne aussi sa meilleure note d'un coup ; sur un tableau vide, il donne <code>-Infinity</code>.</p>`,
        example: `const classe = [
  { nom: "Léa", notes: [12, 15, 9] },
  { nom: "Tom", notes: [8, 14] },
  { nom: "Inès", notes: [] }
];
for (const e of classe) {
  if (e.notes.length === 0) {
    console.log(\`\${e.nom} : pas de note\`);
  } else {
    let total = 0;
    for (const n of e.notes) {
      total = total + n;
    }
    console.log(\`\${e.nom} : \${(total / e.notes.length).toFixed(1)}\`);
  }
}`,
        tryit: 'Enlève le if (garde seulement le else) : que s\'affiche-t-il pour Inès ?'
      }
    },
    steps: {
      predire: { before: 'tableaudansobjet', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: `const eleve = { nom: "Léa", notes: [12, 15, 9] };
console.log(eleve.notes[1]);`, options: ['15', '12', 'Léa', '9'], hints: ['.notes donne le tableau [12, 15, 9] ; [1] est sa deuxième case.'] },
      suivre: { before: 'moyenneeleve', kind: 'trace', ask: 'Pour chaque élève, on additionne ses notes. Remplis nom, n et total après chaque passage sur la ligne total = total + n;.', code: `let nom = "";
let total = 0;
for (const e of eleves) {
  nom = e.nom;
  total = 0;
  for (const n of e.notes) {
    total = total + n;
  }
}`, vars: { eleves: [{ nom: 'Léa', notes: [12, 15, 9] }, { nom: 'Tom', notes: [8, 14] }] }, after: 7, watch: ['nom', 'n', 'total'], hints: ['Quand on passe à Tom, total repart de 0 : la ligne total = 0; est dans la boucle des élèves.'] },
      viser: { kind: 'aimw', ask: 'Écris l\'accès à la case allumée (trois étages : l\'élève, la propriété, le numéro de la note).', var: 'classe', vars: { classe: [{ nom: 'Léa', notes: [12, 15, 9] }, { nom: 'Tom', notes: [8, 14, 17, 11] }, { nom: 'Inès', notes: [16] }] }, target: '[1].notes[2]', hints: ['Le numéro de l\'objet (à partir de 0), puis .notes, puis le numéro de la note dans le tableau (à partir de 0).'] },
      comprendre: {},
      completer: { kind: 'complete', ask: 'Affiche la moyenne des notes de l\'élève eleve, avec une décimale.', template: `let total = 0;
for (const n of [[]]) {
  total = total + [[]];
}
console.log((total / [[]]).toFixed(1));`, fill: ['eleve.notes', 'n', 'eleve.notes.length'], words: ['eleve.notes', 'eleve', 'n', 'total', 'eleve.notes.length', 'eleve.length'], ref: `let total = 0;
for (const n of eleve.notes) {
  total = total + n;
}
console.log((total / eleve.notes.length).toFixed(1));`, vars: { eleve: { nom: 'Léa', notes: [12, 15, 9] } }, hidden: [{ vars: { eleve: { nom: 'Tom', notes: [8, 14] } }, label: 'deux notes' }, { vars: { eleve: { nom: 'Inès', notes: [17] } }, label: 'une seule note' }, { vars: { eleve: { nom: 'Zoé', notes: [13, 14, 14] } } }], hints: ['On parcourt le tableau des notes de l\'élève, et on divise par le nombre de ces notes.', 'for (const n of eleve.notes) { … }\nconsole.log((total / eleve.….length).toFixed(1));'] },
      reparer: { kind: 'repair', ask: 'Ce programme doit afficher le total des notes de chaque élève, « Léa : 36 ». Le total de Tom contient celui de Léa : répare-le.', starter: `let total = 0;
for (const e of eleves) {
  for (const n of e.notes) {
    total = total + n;
  }
  console.log(\`\${e.nom} : \${total}\`);
}`, ref: `for (const e of eleves) {
  let total = 0;
  for (const n of e.notes) {
    total = total + n;
  }
  console.log(\`\${e.nom} : \${total}\`);
}`, vars: { eleves: [{ nom: 'Léa', notes: [12, 15, 9] }, { nom: 'Tom', notes: [8, 14, 10] }, { nom: 'Inès', notes: [16, 11, 13] }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', notes: [10, 20] }, { nom: 'Nora', notes: [] }] }, label: 'deux notes, puis aucune note' }, { vars: { eleves: [{ nom: 'Sami', notes: [5, 5, 5, 5] }] }, label: 'quatre notes' }], traps: [`for (const e of eleves) {
  let total = 0;
  for (let i = 0; i < 3; i++) {
    total = total + e.notes[i];
  }
  console.log(\`\${e.nom} : \${total}\`);
}`], ir: [{ re: /<\s*3\s*;/, text: 'Les élèves n\'ont pas tous 3 notes : parcours le tableau avec <code>for (const n of e.notes)</code>, ou va jusqu\'à <code>e.notes.length</code>.' }], hints: ['Chaque élève a son propre total : où faut-il le remettre à 0 ?', 'for (const e of eleves) {\n  let total = 0;\n  …\n}'] },
      ecrire1: { kind: 'write', ask: 'Affiche, pour chaque élève, son nombre de notes sous la forme « Léa : 2 notes ».', ref: `for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.notes.length} notes\`);
}`, vars: { eleves: [{ nom: 'Léa', notes: [12, 15] }, { nom: 'Tom', notes: [8, 14] }] }, hidden: [{ vars: { eleves: [{ nom: 'Inès', notes: [16, 11, 13] }, { nom: 'Zoé', notes: [9] }] }, label: 'trois notes, puis une seule' }, { vars: { eleves: [{ nom: 'Hugo', notes: [] }] }, label: 'un élève sans note' }], traps: [`for (const e of eleves) {
  console.log(\`\${e.nom} : \${eleves.length} notes\`);
}`], ir: [{ re: /\be\.length/, text: 'Un objet n\'a pas de <code>length</code> : <code>e.length</code> vaut <code>undefined</code>. Les notes, c\'est le tableau <code>e.notes</code> : <code>e.notes.length</code>.' }, { re: /eleves\.length/, text: '<code>eleves.length</code> compte les élèves. Les notes d\'un élève : <code>e.notes.length</code>.' }], hints: ['length compte les cases d\'un tableau : demande-le au tableau des notes de l\'élève.', 'for (const e of eleves) {\n  console.log(`${e.nom} : ${e.notes.…} notes`);\n}'] },
      ecrire2: { kind: 'write', ask: 'Affiche la moyenne de chaque élève avec une décimale, « Léa : 12.0 », ou « Léa : pas de note » s\'il n\'a aucune note.', ref: `for (const e of eleves) {
  if (e.notes.length === 0) {
    console.log(\`\${e.nom} : pas de note\`);
  } else {
    let total = 0;
    for (const n of e.notes) {
      total = total + n;
    }
    console.log(\`\${e.nom} : \${(total / e.notes.length).toFixed(1)}\`);
  }
}`, vars: { eleves: [{ nom: 'Léa', notes: [12, 15, 9] }, { nom: 'Tom', notes: [8, 14] }, { nom: 'Inès', notes: [16] }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', notes: [] }, { nom: 'Nora', notes: [13, 14] }] }, label: 'Hugo n\'a aucune note' }, { vars: { eleves: [{ nom: 'Sami', notes: [10, 11, 11] }] } }], traps: [`for (const e of eleves) {
  let total = 0;
  for (const n of e.notes) {
    total = total + n;
  }
  console.log(\`\${e.nom} : \${(total / e.notes.length).toFixed(1)}\`);
}`], ir: [{ re: /\/\s*eleves\.length/, text: 'On divise par le nombre de notes <b>de l\'élève</b> : <code>e.notes.length</code>.' }, { out: function (o) { return /NaN/.test(o); }, text: 'Un élève sans note : <code>0 / 0</code> vaut <code>NaN</code>. Teste <code>e.notes.length === 0</code> avant de diviser.' }], hints: ['Pour chaque élève : s\'il n\'a pas de note, le dire ; sinon, le total de ses notes divisé par leur nombre.', 'for (const e of eleves) {\n  if (e.notes.length === 0) { … }\n  else { let total = 0; … (total / e.notes.length).toFixed(1) … }\n}'] },
      ecrire3: { kind: 'write', ask: 'Affiche, une seule fois chacun, le nom des élèves qui ont au moins une note sous 10.', ref: `for (const e of eleves) {
  let faible = false;
  for (const n of e.notes) {
    if (n < 10) {
      faible = true;
    }
  }
  if (faible) {
    console.log(e.nom);
  }
}`, vars: { eleves: [{ nom: 'Léa', notes: [12, 15] }, { nom: 'Tom', notes: [14, 11] }, { nom: 'Inès', notes: [16, 8] }] }, hidden: [{ vars: { eleves: [{ nom: 'Tom', notes: [9, 7] }, { nom: 'Léa', notes: [12] }] }, label: 'Tom a deux notes sous 10, Léa aucune' }, { vars: { eleves: [{ nom: 'Hugo', notes: [] }, { nom: 'Zoé', notes: [10, 10] }] }, label: 'personne' }], traps: [`let faible = false;
for (const e of eleves) {
  for (const n of e.notes) {
    if (n < 10) {
      faible = true;
    }
  }
  if (faible) {
    console.log(e.nom);
  }
}`, `for (const e of eleves) {
  for (const n of e.notes) {
    if (n < 10) {
      console.log(e.nom);
    }
  }
}`], hints: ['Pour chaque élève, un drapeau remis à false, qui passe à true si une note est sous 10 ; on affiche après la boucle des notes.', 'for (const e of eleves) {\n  let faible = false;\n  for (const n of e.notes) { … }\n  if (faible) { console.log(…); }\n}'] },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  /* ——— N41 · grouping ——— */
  C.level({
    id: 'N41', chapter: 5, num: 41, title: 'Regrouper', summary: 'parSalle[s.salle] ??= [] · push · compter par groupe', notions: ['regrouper'],
    lessons: {
      groupe: {
        title: 'Ranger par groupe',
        html: `<p>On veut la liste des spécimens <b>de chaque salle</b> : R1 → Trilobite, Ammonite ; R3 → Loup gris… On construit un objet dont les <b>propriétés sont les salles</b>, et les valeurs des <b>tableaux de noms</b> :</p>
<div class="rule"><span class="kw">const</span> parSalle = {};<br><span class="kw">for</span> (<span class="kw">const</span> s <span class="kw">of</span> specimens) {<br>  parSalle[s.salle] ??= [];         <span class="c">// la première fois : un tableau vide</span><br>  parSalle[s.salle].<span class="fn">push</span>(s.nom);  <span class="c">// on range le nom au bout</span><br>}</div>
<ul><li><code>parSalle[s.salle]</code> : la propriété dont le nom est la salle du spécimen, par exemple <code>parSalle["R1"]</code>, c'est-à-dire <code>parSalle.R1</code> ;</li><li><code>??= []</code> : « si elle n'existe pas encore (<code>undefined</code>), mets-y un tableau vide ». On peut aussi l'écrire <code>if (parSalle[s.salle] === undefined) { parSalle[s.salle] = []; }</code> ;</li><li><code>.push(s.nom)</code> ajoute le nom <b>au bout</b> du tableau de cette salle.</li></ul>
<p>Résultat : <code>{ R1: ["Trilobite", "Ammonite"], R3: ["Loup gris"] }</code>. On l'affiche avec <code>for…in</code>, qui donne chaque salle, dans l'ordre où elles sont apparues :</p>
<div class="rule"><span class="kw">for</span> (<span class="kw">const</span> salle <span class="kw">in</span> parSalle) {<br>  <span class="fn">console.log</span>(\`\${salle} : \${parSalle[salle].join(", ")}\`);<br>}</div>
<p><b>Les deux pièges</b> : sans <code>??= []</code>, la première salle n'a pas encore de tableau, et <code>push</code> arrête tout : « Cannot read properties of undefined (reading 'push') ». Et <code>parSalle[s.salle] = s.nom;</code> <b>remplace</b> la valeur à chaque spécimen : il ne reste que le dernier nom de chaque salle.</p>`,
        example: `const specimens = [
  { nom: "Trilobite", salle: "R1" },
  { nom: "Loup gris", salle: "R3" },
  { nom: "Ammonite", salle: "R1" }
];
const parSalle = {};
for (const s of specimens) {
  parSalle[s.salle] ??= [];
  parSalle[s.salle].push(s.nom);
}
console.log(parSalle);
for (const salle in parSalle) {
  console.log(\`\${salle} : \${parSalle[salle].join(", ")}\`);
}`,
        tryit: 'Enlève la ligne ??= [] et lis l\'erreur. Remets-la, puis remplace les deux lignes par parSalle[s.salle] = s.nom; : qui reste en R1 ?'
      },
      compter: {
        title: 'Compter et additionner par groupe',
        html: `<p>Pour <b>compter</b> les spécimens de chaque classe, la valeur d'une propriété est un nombre, qu'on augmente de 1. La première fois, la propriété n'existe pas encore : <code>?? 0</code> (chapitre 4) part de 0.</p>
<div class="rule"><span class="kw">const</span> nb = {};<br><span class="kw">for</span> (<span class="kw">const</span> s <span class="kw">of</span> specimens) {<br>  nb[s.classe] = (nb[s.classe] ?? 0) + 1;<br>}</div>
<p>Pour <b>additionner</b> la valeur par salle, même forme : <code>total[s.salle] = (total[s.salle] ?? 0) + s.valeur;</code></p>
<ul><li>Sans <code>?? 0</code>, la première fois, <code>nb[s.classe]</code> vaut <code>undefined</code>, et <code>undefined + 1</code> donne <code>NaN</code> : tout le compte est perdu.</li><li>On ne crée pas les groupes à la main (<code>{ Fossiles: 0, Oiseaux: 0 }</code>) : on ne sait pas d'avance quelles classes la collection contient. Les groupes apparaissent dans l'ordre où on les rencontre.</li><li><code>Object.keys(parSalle).length</code> compte les <b>groupes</b> (les salles) ; <code>parSalle.R1.length</code> compte les spécimens <b>d'une</b> salle.</li></ul>`,
        example: `const specimens = [
  { nom: "Trilobite", classe: "Fossiles" },
  { nom: "Aigle", classe: "Oiseaux" },
  { nom: "Ammonite", classe: "Fossiles" }
];
const nb = {};
for (const s of specimens) {
  nb[s.classe] = (nb[s.classe] ?? 0) + 1;
}
for (const classe in nb) {
  console.log(\`\${classe} : \${nb[classe]}\`);
}`,
        tryit: 'Remplace (nb[s.classe] ?? 0) + 1 par nb[s.classe] + 1 : que deviennent les comptes ?'
      }
    },
    steps: {
      predire: { before: 'groupe', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ? Regarde bien la ligne qui range le nom.', code: `const parSalle = {};
for (const s of specimens) {
  parSalle[s.salle] = s.nom;
}
console.log(parSalle.R1);`, vars: { specimens: [{ nom: 'Trilobite', salle: 'R1' }, { nom: 'Loup gris', salle: 'R3' }, { nom: 'Ammonite', salle: 'R1' }] }, options: ['Ammonite', 'Trilobite', 'Trilobite, Ammonite', '[ \'Trilobite\', \'Ammonite\' ]'], hints: ['Il n\'y a pas de push : chaque spécimen de R1 remplace le précédent.'] },
      suivre: { before: 'compter', kind: 'trace', ask: 'On compte les spécimens de chaque classe. Remplis k et vu après chaque passage sur la ligne vu = nb[k];.', code: `const nb = {};
let k = "";
let vu = 0;
for (const s of specimens) {
  k = s.classe;
  nb[k] = (nb[k] ?? 0) + 1;
  vu = nb[k];
}`, vars: { specimens: [{ nom: 'Trilobite', classe: 'Fossiles' }, { nom: 'Aigle', classe: 'Oiseaux' }, { nom: 'Ammonite', classe: 'Fossiles' }, { nom: 'Lynx', classe: 'Mammifères' }, { nom: 'Oursin', classe: 'Fossiles' }] }, after: 7, watch: ['k', 'vu'], hints: ['Chaque classe a son propre compteur : celui des Fossiles passe à 2 au troisième spécimen, celui des Oiseaux reste à 1.'] },
      viser: { kind: 'aim', ask: 'Touche la case parSalle.R3[1].', var: 'parSalle', vars: { parSalle: { R1: ['Trilobite', 'Ammonite'], R2: ['Aigle'], R3: ['Loup gris', 'Lynx'] } }, target: '.R3[1]', hints: ['.R3 choisit le tableau de la salle R3 ; [1] sa deuxième case.'] },
      comprendre: {},
      completer: { kind: 'complete', ask: 'Range les noms des spécimens par classe, puis affiche chaque classe avec ses spécimens : « Fossiles : Trilobite, Ammonite ».', template: `const parClasse = {};
for (const s of specimens) {
  parClasse[s.classe] [[]] [];
  parClasse[s.classe].[[]]([[]]);
}
for (const classe in parClasse) {
  console.log(\`\${classe} : \${parClasse[classe].join(", ")}\`);
}`, fill: ['??=', 'push', 's.nom'], words: ['??=', '=', 'push', 'pop', 's.nom', 's.classe'], ref: `const parClasse = {};
for (const s of specimens) {
  parClasse[s.classe] ??= [];
  parClasse[s.classe].push(s.nom);
}
for (const classe in parClasse) {
  console.log(\`\${classe} : \${parClasse[classe].join(", ")}\`);
}`, vars: { specimens: [{ nom: 'Trilobite', classe: 'Fossiles' }, { nom: 'Aigle', classe: 'Oiseaux' }, { nom: 'Ammonite', classe: 'Fossiles' }, { nom: 'Hibou', classe: 'Oiseaux' }] }, hidden: [{ vars: { specimens: [{ nom: 'Lynx', classe: 'Mammifères' }] }, label: 'un seul spécimen' }, { vars: { specimens: [] }, label: 'une collection vide' }, { vars: { specimens: [{ nom: 'Quartz', classe: 'Minéraux' }, { nom: 'Opale', classe: 'Minéraux' }, { nom: 'Pyrite', classe: 'Minéraux' }] }, label: 'une seule classe' }], hints: ['La première fois qu\'une classe apparaît, elle reçoit un tableau vide ; ensuite, on range le nom au bout. Attention : = remettrait le tableau à vide à chaque spécimen.', 'parClasse[s.classe] ??= [];\nparClasse[s.classe].push(s.…);'] },
      reparer: { kind: 'repair', ask: 'Ce programme doit afficher chaque salle avec tous ses spécimens : « R1 : Trilobite, Ammonite ». Il n\'en garde qu\'un par salle : répare-le.', starter: `const parSalle = {};
for (const s of specimens) {
  parSalle[s.salle] = s.nom;
}
for (const salle in parSalle) {
  console.log(\`\${salle} : \${parSalle[salle]}\`);
}`, ref: `const parSalle = {};
for (const s of specimens) {
  parSalle[s.salle] ??= [];
  parSalle[s.salle].push(s.nom);
}
for (const salle in parSalle) {
  console.log(\`\${salle} : \${parSalle[salle].join(", ")}\`);
}`, vars: { specimens: [{ nom: 'Trilobite', salle: 'R1' }, { nom: 'Aigle', salle: 'R2' }, { nom: 'Ammonite', salle: 'R1' }, { nom: 'Hibou', salle: 'R2' }] }, hidden: [{ vars: { specimens: [{ nom: 'Lynx', salle: 'R2' }, { nom: 'Quartz', salle: 'R5' }, { nom: 'Opale', salle: 'R2' }] }, label: 'R2 d\'abord, puis une salle R5' }, { vars: { specimens: [] }, label: 'une collection vide' }], traps: [`const parSalle = { R1: [], R2: [] };
for (const s of specimens) {
  parSalle[s.salle].push(s.nom);
}
for (const salle in parSalle) {
  console.log(\`\${salle} : \${parSalle[salle].join(", ")}\`);
}`], ir: [{ re: /parSalle\s*=\s*\{\s*R/, text: 'Ne crée pas les salles à la main : on ne sait pas d\'avance lesquelles la collection contient. <code>parSalle[s.salle] ??= [];</code> crée chaque salle quand elle apparaît.' }], hints: ['Il faut ajouter le nom au tableau de la salle, pas remplacer : un tableau vide la première fois (??= []), puis push. Enfin join assemble le tableau.', 'parSalle[s.salle] ??= [];\nparSalle[s.salle].push(s.nom);\n…\nconsole.log(`${salle} : ${parSalle[salle].join(", ")}`);'] },
      ecrire1: { kind: 'write', ask: 'Affiche le nombre de spécimens de chaque classe, « Fossiles : 3 », dans l\'ordre où les classes apparaissent. Si la collection est vide, affiche « Collection vide ».', ref: `if (specimens.length === 0) {
  console.log("Collection vide");
}
const nb = {};
for (const s of specimens) {
  nb[s.classe] = (nb[s.classe] ?? 0) + 1;
}
for (const classe in nb) {
  console.log(\`\${classe} : \${nb[classe]}\`);
}`, vars: { specimens: [{ nom: 'Trilobite', classe: 'Fossiles' }, { nom: 'Aigle', classe: 'Oiseaux' }, { nom: 'Ammonite', classe: 'Fossiles' }, { nom: 'Hibou', classe: 'Oiseaux' }, { nom: 'Oursin', classe: 'Fossiles' }] }, hidden: [{ vars: { specimens: [] }, label: 'une collection vide' }, { vars: { specimens: [{ nom: 'Lynx', classe: 'Mammifères' }, { nom: 'Quartz', classe: 'Minéraux' }, { nom: 'Opale', classe: 'Minéraux' }] }, label: 'des Mammifères et des Minéraux' }], traps: [`const nb = {};
for (const s of specimens) {
  nb[s.classe] = (nb[s.classe] ?? 0) + 1;
}
for (const classe in nb) {
  console.log(\`\${classe} : \${nb[classe]}\`);
}`, `if (specimens.length === 0) {
  console.log("Collection vide");
}
const nb = { Fossiles: 0, Oiseaux: 0 };
for (const s of specimens) {
  nb[s.classe]++;
}
for (const classe in nb) {
  console.log(\`\${classe} : \${nb[classe]}\`);
}`], ir: [{ re: /nb\s*=\s*\{\s*\w/, text: 'Les classes ne sont pas toujours Fossiles et Oiseaux : laisse <code>nb</code> vide au départ, et crée chaque compteur avec <code>?? 0</code>.' }], hints: ['Un compteur par classe : nb[s.classe] = (nb[s.classe] ?? 0) + 1; puis un for…in pour afficher.', 'const nb = {};\nfor (const s of specimens) {\n  nb[s.classe] = (nb[s.classe] ?? 0) + 1;\n}\nfor (const classe in nb) { … }'] },
      ecrire2: { kind: 'write', ask: 'Affiche la valeur totale de chaque salle, « R1 : 1800 € », en ne comptant que les spécimens entrés en 1900 ou après.', ref: `const total = {};
for (const s of specimens) {
  if (s.annee >= 1900) {
    total[s.salle] = (total[s.salle] ?? 0) + s.valeur;
  }
}
for (const salle in total) {
  console.log(\`\${salle} : \${total[salle]} €\`);
}`, vars: { specimens: [{ salle: 'R1', annee: 1911, valeur: 800 }, { salle: 'R3', annee: 1954, valeur: 2500 }, { salle: 'R1', annee: 1898, valeur: 450 }, { salle: 'R1', annee: 1930, valeur: 1000 }, { salle: 'R3', annee: 1987, valeur: 1200 }] }, hidden: [{ vars: { specimens: [{ salle: 'R2', annee: 1900, valeur: 300 }, { salle: 'R2', annee: 1850, valeur: 700 }, { salle: 'R4', annee: 2001, valeur: 50 }] }, label: 'un spécimen entré en 1900 pile' }, { vars: { specimens: [{ salle: 'R5', annee: 1820, valeur: 90 }] }, label: 'aucun spécimen après 1900' }], traps: [`const total = {};
for (const s of specimens) {
  if (s.annee > 1900) {
    total[s.salle] = (total[s.salle] ?? 0) + s.valeur;
  }
}
for (const salle in total) {
  console.log(\`\${salle} : \${total[salle]} €\`);
}`], ir: [{ re: />\s*1900/, text: '« En 1900 ou après » garde 1900 : <code>&gt;=</code>.' }], hints: ['Un if sur l\'année, puis un total par salle avec ?? 0.', 'const total = {};\nfor (const s of specimens) {\n  if (s.annee >= 1900) {\n    total[s.salle] = (total[s.salle] ?? 0) + s.valeur;\n  }\n}\nfor (const salle in total) { … }'] },
      ecrire3: { kind: 'write', ask: 'Affiche chaque classe avec son nombre de spécimens et leurs noms : « Fossiles (2) : Trilobite, Ammonite ».', ref: `const parClasse = {};
for (const s of specimens) {
  parClasse[s.classe] ??= [];
  parClasse[s.classe].push(s.nom);
}
for (const classe in parClasse) {
  const noms = parClasse[classe];
  console.log(\`\${classe} (\${noms.length}) : \${noms.join(", ")}\`);
}`, vars: { specimens: [{ nom: 'Trilobite', classe: 'Fossiles' }, { nom: 'Aigle', classe: 'Oiseaux' }, { nom: 'Ammonite', classe: 'Fossiles' }, { nom: 'Hibou', classe: 'Oiseaux' }] }, hidden: [{ vars: { specimens: [{ nom: 'Lynx', classe: 'Mammifères' }, { nom: 'Quartz', classe: 'Minéraux' }, { nom: 'Opale', classe: 'Minéraux' }, { nom: 'Dodo', classe: 'Oiseaux' }, { nom: 'Pyrite', classe: 'Minéraux' }] }, label: 'trois classes de tailles différentes' }, { vars: { specimens: [{ nom: 'Opale', classe: 'Minéraux' }] }, label: 'un seul spécimen' }], traps: [`const parClasse = {};
for (const s of specimens) {
  parClasse[s.classe] ??= [];
  parClasse[s.classe].push(s.nom);
}
for (const classe in parClasse) {
  const noms = parClasse[classe];
  console.log(\`\${classe} (\${Object.keys(parClasse).length}) : \${noms.join(", ")}\`);
}`], ir: [{ re: /Object\.keys\s*\(\s*parClasse\s*\)\.length/, text: '<code>Object.keys(parClasse).length</code> compte les classes. Les spécimens d\'une classe, c\'est son tableau : <code>parClasse[classe].length</code>.' }], hints: ['Regroupe les noms par classe, puis, pour chaque classe, la longueur de son tableau et join.', 'for (const classe in parClasse) {\n  const noms = parClasse[classe];\n  console.log(`${classe} (${noms.length}) : ${noms.join(", ")}`);\n}'] },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  C.mastery({
    id: 'M17', chapter: 5, title: 'Tableaux dans des objets', covers: ['N40', 'N41'], draw: 3,
    pool: [
      { ask: 'Affiche toutes les notes de l\'élève eleve, séparées par une espace.', ref: 'console.log(eleve.notes.join(" "));', vars: { eleve: { nom: 'Léa', notes: [12, 15, 9] } }, hidden: [{ vars: { eleve: { nom: 'Tom', notes: [8, 14] } }, label: 'deux notes' }, { vars: { eleve: { nom: 'Inès', notes: [17, 11, 13, 10] } }, label: 'quatre notes' }], traps: [`let texte = "";
for (let i = 0; i < 3; i++) {
  texte = texte + eleve.notes[i] + " ";
}
console.log(texte);`], hints: ['Le tableau des notes est eleve.notes ; join l\'assemble.', 'console.log(eleve.….join(" "));'] },
      { ask: 'Affiche la meilleure note de l\'élève eleve, ou « pas de note » s\'il n\'en a aucune.', ref: `if (eleve.notes.length === 0) {
  console.log("pas de note");
} else {
  console.log(Math.max(...eleve.notes));
}`, vars: { eleve: { nom: 'Léa', notes: [12, 15, 9] } }, hidden: [{ vars: { eleve: { nom: 'Tom', notes: [] } }, label: 'aucune note' }, { vars: { eleve: { nom: 'Inès', notes: [7] } }, label: 'une seule note' }], traps: ['console.log(Math.max(...eleve.notes));'], ir: [{ out: function (o) { return /Infinity/.test(o); }, text: 'Sur un tableau vide, <code>Math.max(...t)</code> donne <code>-Infinity</code> : teste d\'abord <code>eleve.notes.length === 0</code>.' }], hints: ['Le tableau vide d\'abord ; sinon Math.max avec ... sur le tableau des notes (ou une boucle qui part de la première note).', 'if (eleve.notes.length === 0) {\n  console.log("pas de note");\n} else {\n  console.log(Math.max(...eleve.notes));\n}'] },
      { ask: 'Affiche le nombre total de notes de toute la classe.', ref: `let n = 0;
for (const e of eleves) {
  n = n + e.notes.length;
}
console.log(n);`, vars: { eleves: [{ nom: 'Léa', notes: [12, 15, 9] }, { nom: 'Tom', notes: [8, 14, 10] }, { nom: 'Inès', notes: [16, 11, 13] }] }, hidden: [{ vars: { eleves: [{ nom: 'Léa', notes: [12, 15] }, { nom: 'Tom', notes: [8, 14, 10, 19] }] }, label: 'des élèves qui n\'ont pas le même nombre de notes' }, { vars: { eleves: [{ nom: 'Hugo', notes: [] }] }, label: 'un élève sans note' }], traps: ['console.log(eleves.length * eleves[0].notes.length);'], hints: ['Pour chaque élève, on ajoute le nombre de SES notes.', 'let n = 0;\nfor (const e of eleves) {\n  n = n + e.….length;\n}\nconsole.log(n);'] },
      { ask: 'Affiche la meilleure note de chaque élève, « Léa : 15 », ou « Léa : pas de note ».', ref: `for (const e of eleves) {
  if (e.notes.length === 0) {
    console.log(\`\${e.nom} : pas de note\`);
  } else {
    console.log(\`\${e.nom} : \${Math.max(...e.notes)}\`);
  }
}`, vars: { eleves: [{ nom: 'Léa', notes: [12, 15, 9] }, { nom: 'Tom', notes: [8, 14] }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', notes: [] }, { nom: 'Nora', notes: [3] }] }, label: 'Hugo n\'a aucune note' }, { vars: { eleves: [{ nom: 'Sami', notes: [11, 19, 4] }] } }], traps: [`for (const e of eleves) {
  console.log(\`\${e.nom} : \${Math.max(...e.notes)}\`);
}`], hints: ['Pour chaque élève : le tableau vide d\'abord, sinon le maximum de ses notes.', 'for (const e of eleves) {\n  if (e.notes.length === 0) { … }\n  else { … Math.max(...e.notes) … }\n}'] },
      { ask: 'Affiche, une seule fois chacun, le nom des élèves qui ont eu au moins un 20.', ref: `for (const e of eleves) {
  let vingt = false;
  for (const n of e.notes) {
    if (n === 20) {
      vingt = true;
    }
  }
  if (vingt) {
    console.log(e.nom);
  }
}`, vars: { eleves: [{ nom: 'Léa', notes: [12, 15] }, { nom: 'Tom', notes: [14, 11] }, { nom: 'Inès', notes: [20, 8] }] }, hidden: [{ vars: { eleves: [{ nom: 'Tom', notes: [20, 20] }, { nom: 'Léa', notes: [12] }] }, label: 'Tom a deux 20, Léa aucun' }, { vars: { eleves: [{ nom: 'Hugo', notes: [] }] }, label: 'un élève sans note' }], traps: [`let vingt = false;
for (const e of eleves) {
  for (const n of e.notes) {
    if (n === 20) {
      vingt = true;
    }
  }
  if (vingt) {
    console.log(e.nom);
  }
}`, `for (const e of eleves) {
  for (const n of e.notes) {
    if (n === 20) {
      console.log(e.nom);
    }
  }
}`], hints: ['Un drapeau par élève, remis à false au début de chaque élève ; on affiche après la boucle des notes.', 'for (const e of eleves) {\n  let vingt = false;\n  for (const n of e.notes) { … }\n  if (vingt) { … }\n}'] },
      { ask: 'Range les spécimens par classe et affiche « Fossiles : Trilobite, Ammonite », une classe par ligne, dans l\'ordre où les classes apparaissent.', ref: `const p = {};
for (const s of specimens) {
  p[s.classe] ??= [];
  p[s.classe].push(s.nom);
}
for (const classe in p) {
  console.log(\`\${classe} : \${p[classe].join(", ")}\`);
}`, vars: { specimens: [{ nom: 'Trilobite', classe: 'Fossiles' }, { nom: 'Aigle', classe: 'Oiseaux' }, { nom: 'Ammonite', classe: 'Fossiles' }] }, hidden: [{ vars: { specimens: [{ nom: 'Lynx', classe: 'Mammifères' }, { nom: 'Hibou', classe: 'Oiseaux' }, { nom: 'Ours', classe: 'Mammifères' }] }, label: 'des Mammifères d\'abord' }, { vars: { specimens: [] }, label: 'une collection vide' }], traps: [`const p = { Fossiles: [], Oiseaux: [] };
for (const s of specimens) {
  p[s.classe].push(s.nom);
}
for (const classe in p) {
  console.log(\`\${classe} : \${p[classe].join(", ")}\`);
}`], hints: ['p[s.classe] ??= []; crée chaque classe quand elle apparaît, push range le nom.', 'const p = {};\nfor (const s of specimens) {\n  p[s.classe] ??= [];\n  p[s.classe].push(s.nom);\n}\nfor (const classe in p) { … }'] },
      { ask: 'Affiche le nombre de spécimens de chaque salle, « R1 : 2 », dans l\'ordre où les salles apparaissent.', ref: `const nb = {};
for (const s of specimens) {
  nb[s.salle] = (nb[s.salle] ?? 0) + 1;
}
for (const salle in nb) {
  console.log(\`\${salle} : \${nb[salle]}\`);
}`, vars: { specimens: [{ nom: 'Trilobite', salle: 'R1' }, { nom: 'Aigle', salle: 'R2' }, { nom: 'Ammonite', salle: 'R1' }, { nom: 'Loup gris', salle: 'R3' }] }, hidden: [{ vars: { specimens: [{ nom: 'Lynx', salle: 'R3' }, { nom: 'Quartz', salle: 'R5' }, { nom: 'Opale', salle: 'R3' }] }, label: 'R3 d\'abord, puis une salle R5' }, { vars: { specimens: [{ nom: 'Dodo', salle: 'R2' }] }, label: 'un seul spécimen' }], traps: [`const nb = { R1: 0, R2: 0, R3: 0 };
for (const s of specimens) {
  nb[s.salle]++;
}
for (const salle in nb) {
  if (nb[salle] > 0) {
    console.log(\`\${salle} : \${nb[salle]}\`);
  }
}`], hints: ['Un compteur par salle, créé avec ?? 0 quand la salle apparaît.', 'const nb = {};\nfor (const s of specimens) {\n  nb[s.salle] = (nb[s.salle] ?? 0) + 1;\n}\nfor (const salle in nb) { … }'] },
      { ask: 'Affiche la valeur totale de chaque classe, « Fossiles : 1250 € », dans l\'ordre où les classes apparaissent.', ref: `const total = {};
for (const s of specimens) {
  total[s.classe] = (total[s.classe] ?? 0) + s.valeur;
}
for (const classe in total) {
  console.log(\`\${classe} : \${total[classe]} €\`);
}`, vars: { specimens: [{ classe: 'Fossiles', valeur: 800 }, { classe: 'Oiseaux', valeur: 1200 }, { classe: 'Fossiles', valeur: 450 }] }, hidden: [{ vars: { specimens: [{ classe: 'Oiseaux', valeur: 300 }, { classe: 'Mammifères', valeur: 2500 }, { classe: 'Oiseaux', valeur: 100 }] }, label: 'des Oiseaux et des Mammifères' }, { vars: { specimens: [{ classe: 'Minéraux', valeur: 150 }] } }], traps: [`const total = { Fossiles: 0, Oiseaux: 0 };
for (const s of specimens) {
  total[s.classe] = total[s.classe] + s.valeur;
}
for (const classe in total) {
  console.log(\`\${classe} : \${total[classe]} €\`);
}`], ir: [{ out: function (o) { return /NaN/.test(o); }, text: 'Une classe qui n\'existait pas encore vaut <code>undefined</code>, et <code>undefined + 300</code> donne <code>NaN</code> : pars de 0 avec <code>?? 0</code>.' }], hints: ['Un total par classe, qui part de 0 avec ?? 0 la première fois.', 'const total = {};\nfor (const s of specimens) {\n  total[s.classe] = (total[s.classe] ?? 0) + s.valeur;\n}\nfor (const classe in total) { … }'] },
      { ask: 'Pour chaque salle, affiche le nom de son spécimen le plus précieux, « R1 : Trilobite » (le premier rencontré en cas d\'égalité).', ref: `const best = {};
for (const s of specimens) {
  const k = s.salle;
  if (best[k] === undefined || s.valeur > best[k].valeur) {
    best[k] = s;
  }
}
for (const salle in best) {
  console.log(\`\${salle} : \${best[salle].nom}\`);
}`, vars: { specimens: [{ nom: 'Trilobite', salle: 'R1', valeur: 800 }, { nom: 'Aigle', salle: 'R2', valeur: 1200 }, { nom: 'Ammonite', salle: 'R1', valeur: 450 }] }, hidden: [{ vars: { specimens: [{ nom: 'Lynx', salle: 'R3', valeur: 3000 }, { nom: 'Dodo', salle: 'R3', valeur: 3000 }] }, label: 'deux spécimens ex æquo en R3' }, { vars: { specimens: [{ nom: 'Quartz', salle: 'R5', valeur: 150 }, { nom: 'Opale', salle: 'R5', valeur: 900 }] } }], traps: [`const best = {};
for (const s of specimens) {
  const k = s.salle;
  if (best[k] === undefined || s.valeur >= best[k].valeur) {
    best[k] = s;
  }
}
for (const salle in best) {
  console.log(\`\${salle} : \${best[salle].nom}\`);
}`], hints: ['Un objet best dont les propriétés sont les salles et les valeurs des objets entiers ; une salle encore absente (undefined) prend le premier spécimen venu.', 'if (best[k] === undefined || s.valeur > best[k].valeur) {\n  best[k] = s;\n}'] },
      { ask: 'Ajoute la note nouvelle au bout des notes de l\'élève numéro i, puis affiche toutes ses notes séparées par une espace.', ref: `eleves[i].notes.push(nouvelle);
console.log(eleves[i].notes.join(" "));`, vars: { eleves: [{ nom: 'Léa', notes: [12, 15] }, { nom: 'Tom', notes: [8, 14] }, { nom: 'Inès', notes: [] }], i: 1, nouvelle: 13 }, hidden: [{ vars: { i: 0, nouvelle: 20 } }, { vars: { i: 2, nouvelle: 9 }, label: 'Inès, qui n\'avait aucune note' }], traps: [`eleves[1].notes.push(nouvelle);
console.log(eleves[1].notes.join(" "));`], hints: ['Trois étages : l\'élève i, son tableau de notes, et push pour ajouter au bout.', 'eleves[i].notes.push(nouvelle);\nconsole.log(eleves[i].….join(" "));'] }
    ]
  });

  /* ——— N42 · building a grid, an array of objects ——— */
  C.level({
    id: 'N42', chapter: 5, num: 42, title: 'Construire', summary: 'remplir une grille · eleves.push({ nom, note })', notions: ['construire'],
    lessons: {
      remplirgrille: {
        title: 'Remplir une grille',
        html: `<p>Jusqu'ici, la grille était donnée. On peut aussi la <b>construire</b> : deux boucles, une ligne à la fois.</p>
<div class="rule"><span class="kw">const</span> g = [];<br><span class="kw">for</span> (<span class="kw">let</span> l = 0; l &lt; nl; l++) {<br>  <span class="kw">const</span> ligne = [];                    <span class="c">// une ligne neuve, vide</span><br>  <span class="kw">for</span> (<span class="kw">let</span> c = 0; c &lt; nc; c++) {<br>    ligne.<span class="fn">push</span>((l + 1) * (c + 1));      <span class="c">// on ajoute une case</span><br>  }<br>  g.<span class="fn">push</span>(ligne);                       <span class="c">// la ligne finie entre dans la grille</span><br>}</div>
<ul><li><code>const ligne = [];</code> se place au début de la boucle des lignes : chaque tour crée <b>un tableau neuf</b>. Placé avant les deux boucles, il n'y aurait qu'<b>un seul</b> tableau, rangé deux fois dans la grille : <code>g.push(ligne)</code> ne recopie pas la ligne, il range <b>le même</b> tableau. Les deux lignes seraient identiques, avec toutes les cases.</li><li>La boucle des lignes s'arrête au nombre de lignes <code>nl</code>, celle des colonnes au nombre de colonnes <code>nc</code>. Les inverser ne se voit pas sur une grille carrée : essaie toujours une grille de 2 lignes et 5 colonnes.</li><li><code>g[l][c] = …;</code> sur une grille vide ne marche pas : <code>g[l]</code> vaut <code>undefined</code>, il n'y a pas encore de ligne. On crée d'abord la ligne.</li></ul>`,
        example: `const nl = 2;
const nc = 5;
const g = [];
for (let l = 0; l < nl; l++) {
  const ligne = [];
  for (let c = 0; c < nc; c++) {
    ligne.push((l + 1) * (c + 1));
  }
  g.push(ligne);
}
for (const ligne of g) {
  console.log(ligne.join(" "));
}`,
        tryit: 'Déplace const ligne = []; avant le premier for : que deviennent les deux lignes ?'
      },
      assembler: {
        title: 'Construire un tableau d\'objets',
        html: `<p>Les données arrivent parfois en <b>tableaux séparés</b> : les noms d'un côté, les notes de l'autre, dans le même ordre. On les assemble en objets :</p>
<div class="rule"><span class="kw">const</span> eleves = [];<br><span class="kw">for</span> (<span class="kw">let</span> i = 0; i &lt; noms.length; i++) {<br>  eleves.<span class="fn">push</span>({ nom: noms[i], note: notes[i] });<br>}</div>
<p>Le même <code>i</code> lit la case <code>i</code> des deux tableaux : Léa va avec 14, Tom avec 9. <code>eleves.push({ … })</code> ajoute <b>un objet entier</b> au bout du tableau.</p>
<p>Quand une variable porte déjà le nom de la propriété, on peut abréger : <code>{ nom, note }</code> veut dire <code>{ nom: nom, note: note }</code>.</p>
<div class="rule"><span class="kw">const</span> nom = noms[i];<br><span class="kw">const</span> note = notes[i];<br>eleves.<span class="fn">push</span>({ nom, note });</div>
<p><b>Le piège</b> : <code>eleves.nom = noms[i];</code>. JavaScript ne dit rien : il colle une propriété <code>nom</code> sur le tableau lui-même, mais aucune case n'est ajoutée. Le tableau reste vide, et la boucle qui l'affiche n'affiche rien.</p>`,
        example: `const noms = ["Léa", "Tom", "Inès"];
const notes = [14, 9, 17];
const eleves = [];
for (let i = 0; i < noms.length; i++) {
  const nom = noms[i];
  const note = notes[i];
  eleves.push({ nom, note });
}
console.log(eleves[2]);
console.log(eleves.length);`,
        tryit: 'Ouvre « Pas à pas » et regarde eleves grandir d\'un objet à chaque tour.'
      }
    },
    steps: {
      predire: { before: 'remplirgrille', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: `const g = [];
for (let l = 0; l < 2; l++) {
  const ligne = [];
  for (let c = 0; c < 3; c++) {
    ligne.push(l + c);
  }
  g.push(ligne);
}
console.log(g[1][2]);`, options: ['3', '2', '5', '12'], hints: ['La case [1][2] est remplie quand l vaut 1 et c vaut 2.'] },
      suivre: { kind: 'trace', ask: 'On construit une table de multiplication. Remplis l, c et v après chaque passage sur la ligne ligne.push(v);.', code: `const g = [];
for (let l = 0; l < 2; l++) {
  const ligne = [];
  for (let c = 0; c < 3; c++) {
    const v = (l + 1) * (c + 1);
    ligne.push(v);
  }
  g.push(ligne);
}`, after: 6, watch: ['l', 'c', 'v'], hints: ['Pour l = 0, c vaut 0, 1, 2 et v vaut 1, 2, 3 ; puis l passe à 1.'] },
      viser: { kind: 'aimw', ask: 'Cette table a été construite avec table[l][c] = (l + 1) × (c + 1). Écris l\'accès à la case allumée.', var: 'table', vars: { table: [[1, 2, 3, 4], [2, 4, 6, 8], [3, 6, 9, 12]] }, target: '[1][3]', hints: ['La case allumée vaut 2 × 4 : l + 1 = 2 et c + 1 = 4.'] },
      comprendre: {},
      completer: { before: 'assembler', kind: 'complete', ask: 'Assemble les tableaux noms et notes en un tableau d\'objets eleves, puis affiche chaque élève « Léa : 14 ».', template: `const eleves = [];
for (let i = 0; i < noms.length; i++) {
  eleves.push({ nom: [[]], note: [[]] });
}
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`, fill: ['noms[i]', 'notes[i]'], words: ['noms[i]', 'notes[i]', 'noms', 'notes', 'i', 'eleves[i]'], ref: `const eleves = [];
for (let i = 0; i < noms.length; i++) {
  eleves.push({ nom: noms[i], note: notes[i] });
}
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`, vars: { noms: ['Léa', 'Tom', 'Inès'], notes: [14, 9, 17] }, hidden: [{ vars: { noms: ['Hugo'], notes: [20] }, label: 'un seul élève' }, { vars: { noms: [], notes: [] }, label: 'des tableaux vides' }, { vars: { noms: ['Nora', 'Sami'], notes: [8, 12] } }], hints: ['Le même i lit le nom et la note.', 'eleves.push({ nom: noms[i], note: notes[…] });'] },
      reparer: { kind: 'repair', ask: 'Ce programme doit assembler noms et notes en objets, puis afficher « Léa : 14 » pour chaque élève. Il n\'affiche rien, sans la moindre erreur : répare-le.', starter: `const eleves = [];
for (let i = 0; i < noms.length; i++) {
  eleves.nom = noms[i];
  eleves.note = notes[i];
}
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`, ref: `const eleves = [];
for (let i = 0; i < noms.length; i++) {
  eleves.push({ nom: noms[i], note: notes[i] });
}
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`, vars: { noms: ['Léa', 'Tom', 'Inès'], notes: [14, 9, 17] }, hidden: [{ vars: { noms: ['Nora', 'Sami'], notes: [8, 12] }, label: 'deux élèves' }, { vars: { noms: ['Jade', 'Paul', 'Emma', 'Hugo', 'Zoé'], notes: [15, 10, 13, 20, 11] }, label: 'cinq élèves' }], traps: [`const eleves = [];
for (let i = 0; i < 3; i++) {
  eleves.push({ nom: noms[i], note: notes[i] });
}
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`], ir: [{ re: /eleves\.nom\s*=/, text: '<code>eleves.nom = …</code> colle une propriété sur le tableau, sans ajouter de case. Pour ajouter un objet au bout du tableau : <code>eleves.push({ nom: …, note: … });</code>' }], hints: ['À chaque tour, il faut ajouter un objet entier au bout du tableau, pas coller une propriété sur le tableau.', 'eleves.push({ nom: noms[i], note: notes[i] });'] },
      ecrire1: { kind: 'write', ask: 'Construis la grille g d\'un damier de nl lignes et nc colonnes : « # » quand l + c est pair, « . » sinon. Affiche-la ensuite, une ligne par ligne, cases collées.', ref: `const g = [];
for (let l = 0; l < nl; l++) {
  const ligne = [];
  for (let c = 0; c < nc; c++) {
    if ((l + c) % 2 === 0) {
      ligne.push("#");
    } else {
      ligne.push(".");
    }
  }
  g.push(ligne);
}
for (const ligne of g) {
  console.log(ligne.join(""));
}`, vars: { nl: 3, nc: 3 }, hidden: [{ vars: { nl: 2, nc: 5 }, label: '2 lignes, 5 colonnes' }, { vars: { nl: 4, nc: 1 }, label: '4 lignes, 1 colonne' }], traps: [`const g = [];
for (let l = 0; l < nl; l++) {
  const ligne = [];
  for (let c = 0; c < nl; c++) {
    if ((l + c) % 2 === 0) {
      ligne.push("#");
    } else {
      ligne.push(".");
    }
  }
  g.push(ligne);
}
for (const ligne of g) {
  console.log(ligne.join(""));
}`], ir: [{ re: /\bc\s*<\s*nl/, text: 'La boucle des colonnes va jusqu\'au nombre de colonnes : <code>c &lt; nc</code>.' }], hints: ['Une ligne neuve à chaque tour de la boucle des lignes ; dans la boucle des colonnes, un if sur (l + c) % 2.', 'const g = [];\nfor (let l = 0; l < nl; l++) {\n  const ligne = [];\n  for (let c = 0; c < nc; c++) { … }\n  g.push(ligne);\n}\nfor (const ligne of g) { … }'] },
      ecrire2: { kind: 'write', ask: 'Assemble noms et notes en un tableau d\'objets eleves, puis affiche seulement les élèves qui ont au moins 10, « Léa : 14 ».', ref: `const eleves = [];
for (let i = 0; i < noms.length; i++) {
  eleves.push({ nom: noms[i], note: notes[i] });
}
for (const e of eleves) {
  if (e.note >= 10) {
    console.log(\`\${e.nom} : \${e.note}\`);
  }
}`, vars: { noms: ['Léa', 'Tom', 'Inès', 'Zoé'], notes: [14, 9, 17, 8] }, hidden: [{ vars: { noms: ['Hugo', 'Nora'], notes: [10, 3] }, label: 'Hugo a 10 pile' }, { vars: { noms: ['Sami', 'Jade', 'Paul', 'Emma', 'Lina', 'Noé'], notes: [12, 5, 11, 19, 7, 15] }, label: 'six élèves' }], traps: [`const eleves = [];
for (let i = 0; i < 4; i++) {
  eleves.push({ nom: noms[i], note: notes[i] });
}
for (const e of eleves) {
  if (e.note >= 10) {
    console.log(\`\${e.nom} : \${e.note}\`);
  }
}`, `const eleves = [];
for (let i = 0; i < noms.length; i++) {
  eleves.push({ nom: noms[i], note: notes[i] });
}
for (const e of eleves) {
  if (e.note > 10) {
    console.log(\`\${e.nom} : \${e.note}\`);
  }
}`], hints: ['D\'abord construire le tableau d\'objets, puis le parcourir avec un if.', 'const eleves = [];\nfor (let i = 0; i < noms.length; i++) {\n  eleves.push({ nom: noms[i], note: notes[i] });\n}\nfor (const e of eleves) {\n  if (…) { … }\n}'] },
      ecrire3: { kind: 'write', ask: 'Place les élèves de noms dans l\'amphithéâtre, par rangs de par places, dans l\'ordre du tableau. Affiche chaque rang : « Rang 1 : Léa Tom Inès ». Le dernier rang peut être incomplet.', ref: `const rangs = [];
for (let i = 0; i < noms.length; i++) {
  const r = Math.floor(i / par);
  rangs[r] ??= [];
  rangs[r].push(noms[i]);
}
for (let r = 0; r < rangs.length; r++) {
  console.log(\`Rang \${r + 1} : \${rangs[r].join(" ")}\`);
}`, vars: { noms: ['Léa', 'Tom', 'Inès', 'Zoé', 'Hugo', 'Nora'], par: 3 }, hidden: [{ vars: { noms: ['Léa', 'Tom', 'Inès', 'Zoé', 'Hugo', 'Nora', 'Sami'], par: 3 }, label: '7 élèves par rangs de 3 (un rang incomplet)' }, { vars: { noms: ['Jade', 'Paul'], par: 3 }, label: '2 élèves, un seul rang incomplet' }], traps: [`for (let r = 0; r < Math.floor(noms.length / par); r++) {
  const rang = [];
  for (let p = 0; p < par; p++) {
    rang.push(noms[r * par + p]);
  }
  console.log(\`Rang \${r + 1} : \${rang.join(" ")}\`);
}`], hints: ['L\'élève numéro i va au rang Math.floor(i / par) : avec 3 places, les élèves 0, 1, 2 au rang 0, les élèves 3, 4, 5 au rang 1… Un rang reçoit un tableau vide la première fois.', 'const rangs = [];\nfor (let i = 0; i < noms.length; i++) {\n  const r = Math.floor(i / par);\n  rangs[r] ??= [];\n  rangs[r].push(noms[i]);\n}\nfor (let r = 0; r < rangs.length; r++) { … }'] },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  /* ——— N43 · sorting ——— */
  C.level({
    id: 'N43', chapter: 5, num: 43, title: 'Trier', summary: 'sort() trie comme du texte · sort((a, b) => a - b) · trier des objets', notions: ['trier'],
    lessons: {
      sorttexte: {
        title: 'sort() trie comme du texte',
        html: `<p>Un tableau sait se trier : <code>t.sort()</code>. Attention, <code>sort</code> <b>modifie le tableau lui-même</b> (et le renvoie aussi) :</p>
<div class="rule"><span class="kw">const</span> noms = ["Tom", "Inès", "Léa"];<br>noms.<span class="fn">sort</span>();                 <span class="c">// noms vaut maintenant ["Inès", "Léa", "Tom"]</span></div>
<p><b>Le grand piège</b> : sans rien entre ses parenthèses, <code>sort()</code> compare tout <b>comme du texte</b>, caractère par caractère, même des nombres. Or le texte "10" passe avant le texte "9", parce que le caractère 1 passe avant le caractère 9 :</p>
<div class="rule"><span class="kw">const</span> t = [10, 9, 1];<br>t.<span class="fn">sort</span>();<br><span class="fn">console.log</span>(t);   <span class="c">// [ 1, 10, 9 ] !</span></div>
<p>Pour trier des <b>nombres</b>, on donne à <code>sort</code> une <b>formule de comparaison</b> :</p>
<div class="rule">t.<span class="fn">sort</span>((a, b) => a - b);   <span class="c">// croissant : [ 1, 9, 10 ]</span><br>t.<span class="fn">sort</span>((a, b) => b - a);   <span class="c">// décroissant : [ 10, 9, 1 ]</span></div>
<p>Recopie la formule telle quelle, le chapitre 6 explique comment elle s'écrit. <code>t.reverse()</code> retourne le tableau, le dernier devenant le premier : ce n'est pas un tri, mais après un tri croissant, il donne l'ordre décroissant.</p>
<p>Pour les textes, <code>sort()</code> suffit, avec deux réserves : les majuscules passent avant les minuscules, et les lettres accentuées après le z (« Émile » après « Zoé »).</p>`,
        example: `const notes = [14, 9, 17, 10];
notes.sort();
console.log(notes);
notes.sort((a, b) => a - b);
console.log(notes);
notes.reverse();
console.log(notes);`,
        tryit: 'Remplace a - b par b - a dans la formule. Puis trie un tableau de noms avec sort() seul.'
      },
      objets: {
        title: 'Trier des objets',
        html: `<p>Comment trier un tableau d'objets ? JavaScript ne sait pas s'il faut trier par nom, par note… La formule de comparaison reçoit <b>deux objets</b> <code>a</code> et <code>b</code>, et on lui dit lequel passe devant :</p>
<div class="rule">eleves.<span class="fn">sort</span>((a, b) => a.note - b.note);   <span class="c">// note croissante</span><br>eleves.<span class="fn">sort</span>((a, b) => b.note - a.note);   <span class="c">// note décroissante</span></div>
<p>Ce que la formule calcule décide de l'ordre : un nombre <b>négatif</b>, <code>a</code> passe devant ; <b>positif</b>, <code>b</code> passe devant ; <b>0</b>, ils gardent leur ordre de départ. Avec <code>a</code> en premier, le tri est <b>croissant</b> ; pour le <b>décroissant</b>, on inverse : <code>b.note - a.note</code>.</p>
<ul><li>Par nom : <code>eleves.sort((a, b) => (a.nom &lt; b.nom ? -1 : 1));</code> (<code>&lt;</code> compare deux textes dans l'ordre alphabétique).</li><li>Deux objets égaux gardent leur ordre de départ : un tri par note laisse les ex æquo dans l'ordre du tableau.</li><li><code>sort</code> trie le tableau lui-même : <code>const tri = eleves.sort(…);</code> ne fait pas une copie triée, <code>tri</code> et <code>eleves</code> sont <b>le même</b> tableau.</li></ul>`,
        example: `const eleves = [
  { nom: "Léa", note: 14 },
  { nom: "Tom", note: 9 },
  { nom: "Inès", note: 17 }
];
eleves.sort((a, b) => b.note - a.note);
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`,
        tryit: 'Échange a et b pour trier dans l\'autre sens, puis trie par nom.'
      }
    },
    steps: {
      predire: { before: 'sorttexte', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: `const t = [10, 9, 1];
t.sort();
console.log(t);`, options: ['[ 1, 10, 9 ]', '[ 1, 9, 10 ]', '[ 10, 9, 1 ]', '[ 9, 10, 1 ]'], hints: ['Sans formule, sort compare comme du texte : "10" commence par 1, et 1 passe avant 9.'] },
      suivre: { kind: 'trace', ask: 'Le tableau est d\'abord trié par note décroissante. Remplis rang, nom et note après chaque passage sur la ligne note = e.note;.', code: `eleves.sort((a, b) => b.note - a.note);
let rang = 0;
let nom = "";
let note = 0;
for (const e of eleves) {
  rang++;
  nom = e.nom;
  note = e.note;
}`, vars: { eleves: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }] }, after: 8, watch: ['rang', 'nom', 'note'], hints: ['Après le tri, la plus haute note vient d\'abord, et chaque nom reste avec sa note : c\'est l\'objet entier qui change de place.'] },
      viser: { kind: 'aim', ask: 'Ce tableau vient d\'être trié par note croissante. Touche le nom de l\'élève qui a la deuxième meilleure note.', var: 'eleves', vars: { eleves: [{ nom: 'Zoé', note: 8 }, { nom: 'Tom', note: 11 }, { nom: 'Léa', note: 14 }, { nom: 'Inès', note: 17 }] }, target: '[2].nom', hints: ['Note croissante : la meilleure est le dernier objet, la deuxième meilleure juste avant.'] },
      comprendre: {},
      completer: { before: 'objets', kind: 'complete', ask: 'Trie les élèves par note décroissante, puis affiche « Inès : 17 », un par ligne.', template: `eleves.sort((a, b) => [[]].note - [[]].note);
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`, fill: ['b', 'a'], words: ['a', 'b', 'e', 'eleves'], ref: `eleves.sort((a, b) => b.note - a.note);
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, hidden: [{ vars: { eleves: [{ nom: 'Nora', note: 12 }, { nom: 'Sami', note: 15 }, { nom: 'Jade', note: 12 }] }, label: 'deux élèves ex æquo' }, { vars: { eleves: [{ nom: 'Hugo', note: 10 }] }, label: 'un seul élève' }], hints: ['Décroissant : c\'est b qui vient en premier dans la soustraction.', 'eleves.sort((a, b) => b.note - a.…);'] },
      reparer: { kind: 'repair', ask: 'Ce programme doit afficher les notes de la plus haute à la plus basse, une par ligne. Le 9 se retrouve en tête : répare-le.', starter: `notes.sort();
notes.reverse();
for (const n of notes) {
  console.log(n);
}`, ref: `notes.sort((a, b) => b - a);
for (const n of notes) {
  console.log(n);
}`, vars: { notes: [14, 9, 17, 11] }, hidden: [{ vars: { notes: [8, 12] }, label: 'deux notes' }, { vars: { notes: [10, 20, 15, 5, 13] }, label: 'cinq notes' }], traps: [`notes.sort((a, b) => b - a);
for (let i = 0; i < 4; i++) {
  console.log(notes[i]);
}`], ir: [{ re: /\.sort\s*\(\s*\)/, text: 'Sans formule, <code>sort()</code> compare comme du texte : "9" passe après "17". Pour des nombres : <code>notes.sort((a, b) => b - a);</code>' }], hints: ['sort() sans rien trie comme du texte. Quelle formule trie des nombres du plus grand au plus petit ?', 'notes.sort((a, b) => b - a);\nfor (const n of notes) { … }'] },
      ecrire1: { kind: 'write', ask: 'Le tableau eleves contient le nom et la note de chaque élève. Affiche « Inès : 17 », un élève par ligne, de la meilleure note à la moins bonne.', ref: `eleves.sort((a, b) => b.note - a.note);
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, hidden: [{ vars: { eleves: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }] }, label: 'Tom a la meilleure note' }, { vars: { eleves: [{ nom: 'Zoé', note: 11 }, { nom: 'Hugo', note: 15 }, { nom: 'Nora', note: 3 }] } }], traps: [`eleves.sort((a, b) => (a.nom < b.nom ? -1 : 1));
for (const e of eleves) {
  console.log(\`\${e.nom} : \${e.note}\`);
}`], ir: [{ re: /a\.nom\s*</, text: 'Ce tri suit l\'ordre alphabétique des noms. Pour les notes, du plus grand au plus petit : <code>(a, b) => b.note - a.note</code>.' }], hints: ['Il faut trier les objets par note, décroissante.', 'eleves.sort((a, b) => b.note - a.note);\nfor (const e of eleves) { … }'] },
      ecrire2: { kind: 'write', ask: 'Affiche les 3 spécimens les plus précieux, du plus précieux au moins précieux, « Mammouth : 12000 € » (moins de 3 si la collection est plus petite).', ref: `specimens.sort((a, b) => b.valeur - a.valeur);
for (let i = 0; i < 3 && i < specimens.length; i++) {
  console.log(\`\${specimens[i].nom} : \${specimens[i].valeur} €\`);
}`, vars: { specimens: [{ nom: 'Trilobite', valeur: 800 }, { nom: 'Mammouth', valeur: 12000 }, { nom: 'Ammonite', valeur: 450 }, { nom: 'Aigle', valeur: 1200 }, { nom: 'Lynx', valeur: 3000 }] }, hidden: [{ vars: { specimens: [{ nom: 'Quartz', valeur: 150 }, { nom: 'Opale', valeur: 900 }] }, label: 'deux spécimens seulement' }, { vars: { specimens: [{ nom: 'Dodo', valeur: 5000 }, { nom: 'Hibou', valeur: 700 }, { nom: 'Ours', valeur: 6000 }, { nom: 'Pyrite', valeur: 80 }] } }], traps: [`specimens.sort((a, b) => b.valeur - a.valeur);
for (let i = 0; i < 3; i++) {
  console.log(\`\${specimens[i].nom} : \${specimens[i].valeur} €\`);
}`], hints: ['Trie par valeur décroissante, puis affiche les premiers objets, sans dépasser la fin du tableau : specimens[2] n\'existe pas s\'il n\'y en a que deux.', 'specimens.sort((a, b) => b.valeur - a.valeur);\nfor (let i = 0; i < 3 && i < specimens.length; i++) { … }'] },
      ecrire3: { kind: 'write', ask: 'Affiche le classement de la classe par note décroissante : « 1. Tom (16) ». Des ex æquo ont le même rang, et le suivant reprend à sa place : 1, 2, 2, 4.', ref: `eleves.sort((a, b) => b.note - a.note);
let rang = 0;
for (let i = 0; i < eleves.length; i++) {
  if (i === 0 || eleves[i].note !== eleves[i - 1].note) {
    rang = i + 1;
  }
  console.log(\`\${rang}. \${eleves[i].nom} (\${eleves[i].note})\`);
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 16 }, { nom: 'Inès', note: 9 }, { nom: 'Zoé', note: 11 }] }, hidden: [{ vars: { eleves: [{ nom: 'Nora', note: 15 }, { nom: 'Sami', note: 18 }, { nom: 'Jade', note: 15 }, { nom: 'Paul', note: 12 }] }, label: 'Nora et Jade ex æquo' }, { vars: { eleves: [{ nom: 'Hugo', note: 10 }] }, label: 'un seul élève' }], traps: [`eleves.sort((a, b) => b.note - a.note);
for (let i = 0; i < eleves.length; i++) {
  console.log(\`\${i + 1}. \${eleves[i].nom} (\${eleves[i].note})\`);
}`], hints: ['Après le tri, le rang est i + 1, sauf quand la note est la même que celle de l\'élève d\'avant : on garde alors le rang précédent.', 'eleves.sort(…);\nlet rang = 0;\nfor (let i = 0; i < eleves.length; i++) {\n  if (i === 0 || eleves[i].note !== eleves[i - 1].note) { rang = i + 1; }\n  console.log(…);\n}'] },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  /* ——— N44 · workshop ——— */
  C.level({
    id: 'N44', chapter: 5, num: 44, title: 'Atelier : données', summary: 'cinq réparations · trois programmes qui mêlent tout', notions: ['grille', 'enregistrements', 'regrouper', 'trier'], atelier: true,
    lessons: {
      lire: {
        title: 'Lire et déboguer des tableaux et des objets',
        html: `<p>Quand un programme sur des tableaux se trompe, regarde d'abord <b>ce que contient le tableau</b> : <code>console.log(t);</code> affiche tout, objets et tableaux intérieurs compris.</p>
<p>Puis lis chaque accès <b>étage par étage</b>, en te demandant à chaque étape « qu'est-ce que j'ai dans la main ? » :</p>
<ul><li><code>eleves</code> : un tableau d'objets ;</li><li><code>eleves[1]</code> : un objet (collé à un texte, il devient « [object Object] ») ;</li><li><code>eleves[1].notes</code> : un tableau de notes ;</li><li><code>eleves[1].notes[0]</code> : un nombre, enfin une seule valeur.</li></ul>
<p>Les erreurs de ce chapitre ont chacune leur signature :</p>
<ul><li>« [object Object] » à l'écran : il manque <code>.nom</code> (ou une autre propriété) ;</li><li>« Cannot read properties of undefined » : ligne et colonne inversées, ou une case qui n'existe pas ;</li><li>« nom is not defined » : une propriété écrite entre crochets sans guillemets, <code>e[nom]</code> ;</li><li><code>undefined</code> à l'écran : une propriété qui n'existe pas (<code>eleves.note</code>, une faute de frappe) ;</li><li><code>NaN</code> : un calcul avec <code>undefined</code> (un compteur sans <code>?? 0</code>) ou <code>0 / 0</code> ;</li><li>un seul nom par groupe : on a remplacé au lieu de <code>push</code> ;</li><li>un nombre au lieu d'un nom : on a gardé la valeur au lieu de l'objet ;</li><li><code>[ 1, 10, 9 ]</code> : un <code>sort()</code> sans formule.</li></ul>`,
        example: `const eleves = [
  { nom: "Léa", notes: [12, 15] },
  { nom: "Tom", notes: [8, 14] }
];
console.log(eleves[1]);
console.log(eleves[1].notes[0]);`,
        tryit: 'Remplace console.log(eleves[1]) par console.log("Élève : " + eleves[1]) : lis ce qui s\'affiche.'
      }
    },
    steps: {
      predire: { before: 'lire', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: 'console.log(eleves[1]);', vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }] }, options: ['{ nom: \'Tom\', note: 9 }', 'Tom 9', '[object Object]', '[ \'Tom\', 9 ]'], hints: ['console.log montre un objet tout entier, avec ses propriétés : ici l\'objet de Tom.'] },
      suivre: { kind: 'trace', ask: 'On cherche la plus grande valeur de chaque salle. Remplis k et m après chaque passage sur la ligne m = max[k];.', code: `const max = {};
let k = "";
let m = 0;
for (const s of specimens) {
  k = s.salle;
  if (max[k] === undefined || s.valeur > max[k]) {
    max[k] = s.valeur;
  }
  m = max[k];
}`, vars: { specimens: [{ salle: 'R1', valeur: 800 }, { salle: 'R2', valeur: 1200 }, { salle: 'R1', valeur: 2500 }, { salle: 'R2', valeur: 300 }, { salle: 'R1', valeur: 450 }] }, after: 9, watch: ['k', 'm'], hints: ['Chaque salle a son propre maximum : une salle qu\'on voit pour la première fois (undefined) prend la valeur du spécimen.'] },
      comprendre: {},
      reparer1: { kind: 'repair', ask: 'Ce programme doit afficher la colonne c de la grille, une case par ligne, de haut en bas. Il affiche une ligne : répare-le.', starter: `for (let l = 0; l < g.length; l++) {
  console.log(g[c][l]);
}`, ref: `for (let l = 0; l < g.length; l++) {
  console.log(g[l][c]);
}`, vars: { g: [[4, 7, 1], [2, 9, 5], [8, 3, 6]], c: 1 }, hidden: [{ vars: { g: [[1, 2, 3, 4, 5], [6, 7, 8, 9, 10]], c: 4 }, label: '2 lignes, 5 colonnes, c = 4' }, { vars: { c: 0 } }], traps: [`for (let l = 0; l < g[0].length; l++) {
  console.log(g[l][c]);
}`], ir: [{ re: /g\s*\[\s*c\s*\]\s*\[\s*l\s*\]/, text: 'Ligne d\'abord, colonne ensuite : <code>g[l][c]</code>.' }, { re: /\bl\s*<\s*g\s*\[\s*0\s*\]\.length/, text: 'On descend la colonne : une case par <b>ligne</b>. La boucle va jusqu\'à <code>g.length</code>, le nombre de lignes.' }], hints: ['Dans g[…][…], quel crochet choisit la ligne ?', 'console.log(g[l][c]);'] },
      reparer2: { kind: 'repair', ask: 'Ce programme doit afficher le nom des élèves qui ont au moins 10. JavaScript s\'arrête sur une erreur : répare-le.', starter: `for (const e of eleves) {
  if (e[note] >= 10) {
    console.log(e[nom]);
  }
}`, ref: `for (const e of eleves) {
  if (e.note >= 10) {
    console.log(e.nom);
  }
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 12 }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', note: 10 }, { nom: 'Nora', note: 9 }] }, label: 'Hugo a 10 pile' }, { vars: { eleves: [] }, label: 'une classe vide' }], traps: [`for (const e of eleves) {
  if (e.note > 10) {
    console.log(e.nom);
  }
}`], ir: [{ re: /\be\s*\[\s*(nom|note)\s*\]/, text: 'Sans guillemets, <code>note</code> et <code>nom</code> sont pris pour des variables. Une propriété se lit avec un point : <code>e.note</code>, <code>e.nom</code>.' }], hints: ['Lis l\'erreur : « note is not defined ». Comment lit-on une propriété ?', 'if (e.note >= 10) {\n  console.log(e.nom);\n}'] },
      reparer3: { kind: 'repair', ask: 'Ce programme doit afficher chaque spécimen de la salle salle sous la forme « - Trilobite », un par ligne. Il affiche « - [object Object] » : répare-le.', starter: `for (let i = 0; i < specimens.length; i++) {
  if (specimens[i].salle === salle) {
    console.log(\`- \${specimens[i]}\`);
  }
}`, ref: `for (let i = 0; i < specimens.length; i++) {
  if (specimens[i].salle === salle) {
    console.log(\`- \${specimens[i].nom}\`);
  }
}`, vars: { specimens: [{ nom: 'Trilobite', salle: 'R1' }, { nom: 'Aigle', salle: 'R2' }, { nom: 'Ammonite', salle: 'R1' }, { nom: 'Hibou', salle: 'R2' }], salle: 'R1' }, hidden: [{ vars: { specimens: [{ nom: 'Lynx', salle: 'R3' }, { nom: 'Quartz', salle: 'R1' }, { nom: 'Opale', salle: 'R1' }, { nom: 'Dodo', salle: 'R2' }, { nom: 'Pyrite', salle: 'R1' }] }, label: 'cinq spécimens, le dernier en R1' }, { vars: { salle: 'R2' } }], traps: [`for (let i = 0; i < 4; i++) {
  if (specimens[i].salle === salle) {
    console.log(\`- \${specimens[i].nom}\`);
  }
}`], ir: [{ out: function (o) { return /\[object Object\]/.test(o); }, text: '<code>specimens[i]</code> est un objet entier : dans un texte, il devient « [object Object] ». Il manque la propriété : <code>specimens[i].nom</code>.' }], hints: ['specimens[i] est tout l\'objet : quelle propriété veux-tu afficher ?', 'console.log(`- ${specimens[i].nom}`);'] },
      reparer4: { kind: 'repair', ask: 'Ce programme doit afficher le spécimen le plus précieux, « Mammouth : 12000 € » (le premier en cas d\'égalité). Il n\'affiche qu\'un nombre : répare-le.', starter: `let max = 0;
for (const s of specimens) {
  if (s.valeur > max) {
    max = s.valeur;
  }
}
console.log(max);`, ref: `let best = specimens[0];
for (const s of specimens) {
  if (s.valeur > best.valeur) {
    best = s;
  }
}
console.log(\`\${best.nom} : \${best.valeur} €\`);`, vars: { specimens: [{ nom: 'Trilobite', valeur: 800 }, { nom: 'Mammouth', valeur: 12000 }, { nom: 'Ammonite', valeur: 450 }] }, hidden: [{ vars: { specimens: [{ nom: 'Caillou', valeur: 0 }, { nom: 'Galet', valeur: 0 }] }, label: 'des spécimens sans valeur (0 €)' }, { vars: { specimens: [{ nom: 'Lynx', valeur: 3000 }, { nom: 'Dodo', valeur: 3000 }] }, label: 'deux spécimens ex æquo' }], traps: [`let best = { nom: "", valeur: 0 };
for (const s of specimens) {
  if (s.valeur > best.valeur) {
    best = s;
  }
}
console.log(\`\${best.nom} : \${best.valeur} €\`);`, `let best = specimens[0];
for (const s of specimens) {
  if (s.valeur >= best.valeur) {
    best = s;
  }
}
console.log(\`\${best.nom} : \${best.valeur} €\`);`], ir: [{ re: /\{\s*nom\s*:\s*""/, text: 'Un faux objet de départ peut gagner : si tous les spécimens valent 0, il n\'est jamais remplacé. Pars de <code>specimens[0]</code>.' }], hints: ['Garde l\'objet entier du meilleur, en partant du premier objet.', 'let best = specimens[0];\nfor (const s of specimens) {\n  if (s.valeur > best.valeur) { best = s; }\n}\nconsole.log(`${best.nom} : ${…} €`);'] },
      reparer5: { kind: 'repair', ask: 'Ce programme doit afficher le nombre de spécimens de chaque salle, « R1 : 3 », dans l\'ordre où les salles apparaissent. Il affiche 1 partout : répare-le.', starter: `const nb = {};
for (const s of specimens) {
  nb[s.salle] = 1;
}
for (const salle in nb) {
  console.log(\`\${salle} : \${nb[salle]}\`);
}`, ref: `const nb = {};
for (const s of specimens) {
  nb[s.salle] = (nb[s.salle] ?? 0) + 1;
}
for (const salle in nb) {
  console.log(\`\${salle} : \${nb[salle]}\`);
}`, vars: { specimens: [{ nom: 'Trilobite', salle: 'R1' }, { nom: 'Aigle', salle: 'R2' }, { nom: 'Ammonite', salle: 'R1' }, { nom: 'Hibou', salle: 'R2' }, { nom: 'Lynx', salle: 'R1' }] }, hidden: [{ vars: { specimens: [{ nom: 'Quartz', salle: 'R5' }, { nom: 'Opale', salle: 'R2' }, { nom: 'Dodo', salle: 'R5' }] }, label: 'R5 d\'abord' }, { vars: { specimens: [] }, label: 'une collection vide' }], traps: [`const nb = { R1: 0, R2: 0 };
for (const s of specimens) {
  nb[s.salle]++;
}
for (const salle in nb) {
  console.log(\`\${salle} : \${nb[salle]}\`);
}`], ir: [{ re: /nb\s*=\s*\{\s*R/, text: 'Ne crée pas les salles à la main : laisse <code>nb</code> vide et pars de 0 avec <code>?? 0</code>.' }, { out: function (o) { return /NaN/.test(o); }, text: '<code>undefined + 1</code> donne <code>NaN</code> : la première fois, le compteur d\'une salle n\'existe pas. Pars de 0 avec <code>?? 0</code>.' }], hints: ['À chaque spécimen, le compteur de sa salle doit augmenter de 1, pas valoir 1.', 'nb[s.salle] = (nb[s.salle] ?? 0) + 1;'] },
      ecrire1: { kind: 'write', ask: 'Bulletin : pour chaque élève, affiche « Léa : 12.0 » avec sa moyenne à une décimale, ou « Inès : pas de note ». Puis une dernière ligne « Meilleure moyenne : Léa » (le premier en cas d\'égalité ; un élève sans note ne compte pas ; « personne » si aucun élève n\'a de note).', ref: `let best = null;
let bestMoy = 0;
for (const e of eleves) {
  if (e.notes.length === 0) {
    console.log(\`\${e.nom} : pas de note\`);
  } else {
    let total = 0;
    for (const n of e.notes) {
      total = total + n;
    }
    const moy = total / e.notes.length;
    console.log(\`\${e.nom} : \${moy.toFixed(1)}\`);
    if (best === null || moy > bestMoy) {
      best = e.nom;
      bestMoy = moy;
    }
  }
}
console.log(\`Meilleure moyenne : \${best ?? "personne"}\`);`, vars: { eleves: [{ nom: 'Léa', notes: [12, 15, 9] }, { nom: 'Tom', notes: [8, 14] }, { nom: 'Inès', notes: [] }] }, hidden: [{ vars: { eleves: [{ nom: 'Nora', notes: [] }, { nom: 'Sami', notes: [15, 16] }, { nom: 'Jade', notes: [16, 15] }] }, label: 'Sami et Jade ex æquo' }, { vars: { eleves: [{ nom: 'Hugo', notes: [] }] }, label: 'personne n\'a de note' }], traps: [`let best = null;
let bestMoy = 0;
for (const e of eleves) {
  if (e.notes.length === 0) {
    console.log(\`\${e.nom} : pas de note\`);
  } else {
    let total = 0;
    for (const n of e.notes) {
      total = total + n;
    }
    const moy = total / e.notes.length;
    console.log(\`\${e.nom} : \${moy.toFixed(1)}\`);
    if (best === null || moy >= bestMoy) {
      best = e.nom;
      bestMoy = moy;
    }
  }
}
console.log(\`Meilleure moyenne : \${best ?? "personne"}\`);`], hints: ['Une boucle sur les élèves : le tableau vide d\'abord, sinon la moyenne ; et, en même temps, le nom du meilleur (null tant qu\'aucun élève n\'a de note). Compare les moyennes en nombres, pas les textes de toFixed.', 'let best = null;\nlet bestMoy = 0;\nfor (const e of eleves) {\n  if (e.notes.length === 0) { … }\n  else { const moy = …; console.log(…); if (best === null || moy > bestMoy) { … } }\n}\nconsole.log(`Meilleure moyenne : ${best ?? "personne"}`);'] },
      ecrire2: { kind: 'write', ask: 'Pour chaque salle, dans l\'ordre alphabétique des salles, affiche le nombre de spécimens et leur valeur totale : « R1 : 2 spécimen(s), 1250 € ».', ref: `const nb = {};
const total = {};
for (const s of specimens) {
  nb[s.salle] = (nb[s.salle] ?? 0) + 1;
  total[s.salle] = (total[s.salle] ?? 0) + s.valeur;
}
const salles = Object.keys(nb);
salles.sort();
for (const salle of salles) {
  console.log(\`\${salle} : \${nb[salle]} spécimen(s), \${total[salle]} €\`);
}`, vars: { specimens: [{ salle: 'R1', valeur: 800 }, { salle: 'R2', valeur: 1200 }, { salle: 'R1', valeur: 450 }, { salle: 'R3', valeur: 2500 }] }, hidden: [{ vars: { specimens: [{ salle: 'R3', valeur: 100 }, { salle: 'R1', valeur: 200 }, { salle: 'R3', valeur: 50 }] }, label: 'R3 rencontrée avant R1' }, { vars: { specimens: [] }, label: 'une collection vide' }], traps: [`const nb = {};
const total = {};
for (const s of specimens) {
  nb[s.salle] = (nb[s.salle] ?? 0) + 1;
  total[s.salle] = (total[s.salle] ?? 0) + s.valeur;
}
for (const salle in nb) {
  console.log(\`\${salle} : \${nb[salle]} spécimen(s), \${total[salle]} €\`);
}`], hints: ['Deux objets par salle (un compteur, un total), puis Object.keys donne le tableau des salles, que sort range dans l\'ordre alphabétique.', 'const nb = {};\nconst total = {};\nfor (const s of specimens) { … }\nconst salles = Object.keys(nb);\nsalles.sort();\nfor (const salle of salles) { … total[salle] … }'] },
      ecrire3: { kind: 'write', ask: 'La grille g compte les visiteurs : une ligne par jour (les noms dans jours), une colonne par heure. Affiche le total de chaque jour, « lundi : 50 », puis « Le plus fréquenté : mardi » (le premier en cas d\'égalité).', ref: `let best = 0;
let bestTotal = 0;
for (let j = 0; j < g.length; j++) {
  let total = 0;
  for (let h = 0; h < g[j].length; h++) {
    total = total + g[j][h];
  }
  console.log(\`\${jours[j]} : \${total}\`);
  if (j === 0 || total > bestTotal) {
    best = j;
    bestTotal = total;
  }
}
console.log(\`Le plus fréquenté : \${jours[best]}\`);`, vars: { jours: ['lundi', 'mardi', 'mercredi'], g: [[12, 30, 8], [20, 25, 15], [5, 10, 9]] }, hidden: [{ vars: { jours: ['jeudi', 'vendredi'], g: [[10, 10, 10, 10, 10], [20, 5, 5, 10, 10]] }, label: '2 jours, 5 heures, ex æquo' }, { vars: { g: [[0, 0, 0], [1, 0, 0], [0, 0, 4]] } }], traps: [`let best = 0;
let bestTotal = 0;
for (let j = 0; j < g.length; j++) {
  let total = 0;
  for (let h = 0; h < g.length; h++) {
    total = total + g[j][h];
  }
  console.log(\`\${jours[j]} : \${total}\`);
  if (j === 0 || total > bestTotal) {
    best = j;
    bestTotal = total;
  }
}
console.log(\`Le plus fréquenté : \${jours[best]}\`);`, `let best = 0;
let bestTotal = 0;
for (let j = 0; j < g.length; j++) {
  let total = 0;
  for (const v of g[j]) {
    total = total + v;
  }
  console.log(\`\${jours[j]} : \${total}\`);
  if (j === 0 || total >= bestTotal) {
    best = j;
    bestTotal = total;
  }
}
console.log(\`Le plus fréquenté : \${jours[best]}\`);`], hints: ['Une boucle sur les jours : le total de la ligne (remis à 0 à chaque jour), affiché, puis comparé au meilleur total.', 'let best = 0;\nlet bestTotal = 0;\nfor (let j = 0; j < g.length; j++) {\n  let total = 0;\n  …\n  console.log(`${jours[j]} : ${total}`);\n  if (j === 0 || total > bestTotal) { … }\n}\nconsole.log(`Le plus fréquenté : ${jours[best]}`);'] },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  C.mastery({
    id: 'M18', chapter: 5, title: 'Construire et trier', covers: ['N42', 'N43', 'N44'], draw: 3,
    pool: [
      { ask: 'Construis une grille g de nl lignes et nc colonnes remplie de 0, puis affiche-la, une ligne par ligne, les cases séparées par une espace.', ref: `const g = [];
for (let l = 0; l < nl; l++) {
  const ligne = [];
  for (let c = 0; c < nc; c++) {
    ligne.push(0);
  }
  g.push(ligne);
}
for (const ligne of g) {
  console.log(ligne.join(" "));
}`, vars: { nl: 3, nc: 3 }, hidden: [{ vars: { nl: 2, nc: 5 }, label: '2 lignes, 5 colonnes' }, { vars: { nl: 1, nc: 4 } }], traps: [`const g = [];
for (let l = 0; l < nl; l++) {
  const ligne = [];
  for (let c = 0; c < nl; c++) {
    ligne.push(0);
  }
  g.push(ligne);
}
for (const ligne of g) {
  console.log(ligne.join(" "));
}`], hints: ['Une ligne neuve par tour de la boucle des lignes, nc cases dans chaque ligne.', 'const g = [];\nfor (let l = 0; l < nl; l++) {\n  const ligne = [];\n  for (let c = 0; c < nc; c++) { ligne.push(0); }\n  g.push(ligne);\n}'] },
      { ask: 'Assemble noms et annees en un tableau d\'objets (nom, annee), puis affiche le nom des spécimens entrés avant 1950, un par ligne.', ref: `const specimens = [];
for (let i = 0; i < noms.length; i++) {
  specimens.push({ nom: noms[i], annee: annees[i] });
}
for (const s of specimens) {
  if (s.annee < 1950) {
    console.log(s.nom);
  }
}`, vars: { noms: ['Trilobite', 'Loup gris', 'Ammonite'], annees: [1911, 1954, 1898] }, hidden: [{ vars: { noms: ['Lynx', 'Quartz'], annees: [1930, 2003] }, label: 'deux spécimens' }, { vars: { noms: ['Dodo', 'Opale', 'Hibou', 'Pyrite', 'Ours'], annees: [1880, 1975, 1920, 2011, 1949] }, label: 'cinq spécimens' }], traps: [`const specimens = [];
for (let i = 0; i < 3; i++) {
  specimens.push({ nom: noms[i], annee: annees[i] });
}
for (const s of specimens) {
  if (s.annee < 1950) {
    console.log(s.nom);
  }
}`], hints: ['Le même i lit le nom et l\'année ; puis un for…of avec un if.', 'specimens.push({ nom: noms[i], annee: annees[i] });'] },
      { ask: 'Construis le plan des places : la case de la ligne l et de la colonne c vaut le numéro de la place, en comptant de 1 ligne après ligne (l × nc + c + 1). Affiche-le, une ligne par ligne, les numéros séparés par une espace.', ref: `const g = [];
for (let l = 0; l < nl; l++) {
  const ligne = [];
  for (let c = 0; c < nc; c++) {
    ligne.push(l * nc + c + 1);
  }
  g.push(ligne);
}
for (const ligne of g) {
  console.log(ligne.join(" "));
}`, vars: { nl: 3, nc: 3 }, hidden: [{ vars: { nl: 2, nc: 5 }, label: '2 lignes, 5 colonnes' }, { vars: { nl: 4, nc: 2 } }], traps: [`const g = [];
for (let l = 0; l < nl; l++) {
  const ligne = [];
  for (let c = 0; c < nc; c++) {
    ligne.push(l * nl + c + 1);
  }
  g.push(ligne);
}
for (const ligne of g) {
  console.log(ligne.join(" "));
}`], hints: ['Chaque ligne complète contient nc places : la ligne l commence après l × nc places.', 'for (let l = 0; l < nl; l++) {\n  const ligne = [];\n  for (let c = 0; c < nc; c++) {\n    ligne.push(l * nc + c + 1);\n  }\n  g.push(ligne);\n}'] },
      { ask: 'Affiche les noms de noms dans l\'ordre alphabétique, séparés par une virgule et une espace.', ref: `noms.sort();
console.log(noms.join(", "));`, vars: { noms: ['Inès', 'Léa', 'Tom'] }, hidden: [{ vars: { noms: ['Zoé', 'Hugo', 'Nora'] }, label: 'un tableau dans le désordre' }, { vars: { noms: ['Sami'] } }], traps: ['console.log(noms.join(", "));'], hints: ['sort trie le tableau lui-même ; pour des noms, sans formule, l\'ordre alphabétique convient. join l\'assemble ensuite.', 'noms.sort();\nconsole.log(noms.join(", "));'] },
      { ask: 'Trie les spécimens par année d\'entrée croissante et affiche « 1898 Ammonite », un par ligne.', ref: `specimens.sort((a, b) => a.annee - b.annee);
for (const s of specimens) {
  console.log(\`\${s.annee} \${s.nom}\`);
}`, vars: { specimens: [{ nom: 'Trilobite', annee: 1954 }, { nom: 'Ammonite', annee: 1898 }, { nom: 'Lynx', annee: 1911 }] }, hidden: [{ vars: { specimens: [{ nom: 'Quartz', annee: 1930 }, { nom: 'Dodo', annee: 1880 }, { nom: 'Opale', annee: 2001 }, { nom: 'Hibou', annee: 1999 }] } }, { vars: { specimens: [{ nom: 'Ours', annee: 1975 }] }, label: 'un seul spécimen' }], traps: [`specimens.sort((a, b) => (a.nom < b.nom ? -1 : 1));
for (const s of specimens) {
  console.log(\`\${s.annee} \${s.nom}\`);
}`], hints: ['sort avec la formule de comparaison sur les années, a en premier pour l\'ordre croissant.', 'specimens.sort((a, b) => a.annee - b.…);\nfor (const s of specimens) { … }'] },
      { ask: 'Affiche les 3 meilleures notes du tableau notes, de la plus haute à la plus basse, une par ligne (moins de 3 si le tableau est plus court).', ref: `notes.sort((a, b) => b - a);
for (let i = 0; i < 3 && i < notes.length; i++) {
  console.log(notes[i]);
}`, vars: { notes: [12, 18, 10, 15, 11] }, hidden: [{ vars: { notes: [8, 14] }, label: 'deux notes seulement, dont un 8' }, { vars: { notes: [10, 20, 20, 5] }, label: 'deux 20 et un 5' }], traps: [`notes.sort((a, b) => b - a);
for (let i = 0; i < 3; i++) {
  console.log(notes[i]);
}`, `notes.sort();
notes.reverse();
for (let i = 0; i < 3 && i < notes.length; i++) {
  console.log(notes[i]);
}`], ir: [{ re: /\.sort\s*\(\s*\)/, text: 'Sans formule, <code>sort()</code> compare comme du texte : "8" passe après "14". Pour des nombres : <code>notes.sort((a, b) => b - a);</code>' }], hints: ['Le tri des nombres, décroissant, puis les premières cases sans dépasser la fin du tableau.', 'notes.sort((a, b) => b - a);\nfor (let i = 0; i < 3 && i < notes.length; i++) { … }'] },
      { ask: 'Le tableau visites donne, pour chaque salle, son nombre de visiteurs n. Affiche « R1 : 340 », une salle par ligne, de la plus visitée à la moins visitée.', ref: `visites.sort((a, b) => b.n - a.n);
for (const v of visites) {
  console.log(\`\${v.salle} : \${v.n}\`);
}`, vars: { visites: [{ salle: 'R2', n: 120 }, { salle: 'R1', n: 340 }, { salle: 'R3', n: 90 }] }, hidden: [{ vars: { visites: [{ salle: 'R1', n: 50 }, { salle: 'R2', n: 400 }, { salle: 'R3', n: 210 }] }, label: 'R2 la plus visitée' }, { vars: { visites: [{ salle: 'R4', n: 10 }, { salle: 'R5', n: 70 }] } }], traps: [`visites.sort((a, b) => (a.salle < b.salle ? -1 : 1));
for (const v of visites) {
  console.log(\`\${v.salle} : \${v.n}\`);
}`], hints: ['Trier les objets par n, décroissant.', 'visites.sort((a, b) => b.n - a.n);\nfor (const v of visites) { … }'] },
      { ask: 'Affiche le classement par note décroissante, « 1. Inès (17) ». Des ex æquo ont le même rang, et le suivant reprend à sa place : 1, 2, 2, 4.', ref: `eleves.sort((a, b) => b.note - a.note);
let rang = 0;
for (let i = 0; i < eleves.length; i++) {
  if (i === 0 || eleves[i].note !== eleves[i - 1].note) {
    rang = i + 1;
  }
  console.log(\`\${rang}. \${eleves[i].nom} (\${eleves[i].note})\`);
}`, vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Inès', note: 17 }, { nom: 'Tom', note: 9 }] }, hidden: [{ vars: { eleves: [{ nom: 'Hugo', note: 12 }, { nom: 'Nora', note: 12 }, { nom: 'Sami', note: 8 }] }, label: 'Hugo et Nora ex æquo' }, { vars: { eleves: [{ nom: 'Jade', note: 20 }, { nom: 'Paul', note: 11 }, { nom: 'Emma', note: 11 }, { nom: 'Zoé', note: 11 }] } }], traps: [`eleves.sort((a, b) => b.note - a.note);
for (let i = 0; i < eleves.length; i++) {
  console.log(\`\${i + 1}. \${eleves[i].nom} (\${eleves[i].note})\`);
}`], hints: ['Le rang est i + 1, sauf si la note est la même que celle de l\'élève d\'avant.', 'if (i === 0 || eleves[i].note !== eleves[i - 1].note) {\n  rang = i + 1;\n}'] },
      { ask: 'Range les spécimens par salle, puis affiche chaque salle dans l\'ordre alphabétique avec ses spécimens : « R1 : Trilobite, Ammonite ».', ref: `const p = {};
for (const s of specimens) {
  p[s.salle] ??= [];
  p[s.salle].push(s.nom);
}
const salles = Object.keys(p);
salles.sort();
for (const salle of salles) {
  console.log(\`\${salle} : \${p[salle].join(", ")}\`);
}`, vars: { specimens: [{ nom: 'Trilobite', salle: 'R1' }, { nom: 'Aigle', salle: 'R2' }, { nom: 'Ammonite', salle: 'R1' }] }, hidden: [{ vars: { specimens: [{ nom: 'Lynx', salle: 'R4' }, { nom: 'Quartz', salle: 'R2' }, { nom: 'Opale', salle: 'R4' }] }, label: 'R4 rencontrée avant R2' }, { vars: { specimens: [] }, label: 'une collection vide' }], traps: [`const p = {};
for (const s of specimens) {
  p[s.salle] ??= [];
  p[s.salle].push(s.nom);
}
for (const salle in p) {
  console.log(\`\${salle} : \${p[salle].join(", ")}\`);
}`], hints: ['Regroupe avec ??= [] et push, puis trie le tableau des salles (Object.keys) avant d\'afficher.', 'p[s.salle] ??= [];\np[s.salle].push(s.nom);\n…\nconst salles = Object.keys(p);\nsalles.sort();'] },
      { ask: 'Assemble noms et notes en un tableau d\'objets, trie-le par note décroissante et affiche le nom du premier (le premier du tableau en cas d\'égalité).', ref: `const eleves = [];
for (let i = 0; i < noms.length; i++) {
  eleves.push({ nom: noms[i], note: notes[i] });
}
eleves.sort((a, b) => b.note - a.note);
console.log(eleves[0].nom);`, vars: { noms: ['Léa', 'Tom', 'Inès'], notes: [14, 9, 17] }, hidden: [{ vars: { noms: ['Nora', 'Sami', 'Jade', 'Paul'], notes: [11, 8, 13, 19] }, label: 'quatre élèves, le meilleur en dernier' }, { vars: { noms: ['Hugo', 'Zoé'], notes: [15, 15] }, label: 'deux ex æquo' }], traps: [`const eleves = [];
for (let i = 0; i < 3; i++) {
  eleves.push({ nom: noms[i], note: notes[i] });
}
eleves.sort((a, b) => b.note - a.note);
console.log(eleves[0].nom);`], hints: ['Construire, trier, lire le premier objet.', 'eleves.push({ nom: noms[i], note: notes[i] });\n…\neleves.sort((a, b) => b.note - a.note);\nconsole.log(eleves[0].nom);'] }
    ]
  });

  C.flash({
    id: 'E15', chapter: 5, title: 'Tableaux dans des objets, construire, trier', covers: ['N40', 'N41', 'N42', 'N43', 'N44'],
    pool: [
      { code: 'console.log(e.notes[1]);', vars: { e: { nom: 'Léa', notes: [12, 15, 9] } }, options: ['15', '12', '9', 'Léa'] },
      { code: 'console.log(e.notes.length);', vars: { e: { nom: 'Léa', notes: [12, 15, 9] } }, options: ['3', '2', '1', '36'] },
      { code: 'console.log(c[1].notes[0]);', vars: { c: [{ nom: 'Léa', notes: [12, 15] }, { nom: 'Tom', notes: [8, 14] }] }, options: ['8', '12', '15', '14'] },
      { code: 'console.log(Math.max(...c[0].notes));', vars: { c: [{ nom: 'Léa', notes: [12, 15] }, { nom: 'Tom', notes: [8, 14] }] }, options: ['15', '12', '27', '14'] },
      { code: `const p = {};
for (const x of s) {
  p[x.salle] ??= [];
  p[x.salle].push(x.nom);
}
console.log(p.R1.length);`, vars: { s: [{ nom: 'Trilobite', salle: 'R1' }, { nom: 'Aigle', salle: 'R2' }, { nom: 'Ammonite', salle: 'R1' }] }, options: ['2', '1', '3', '0'] },
      { code: `const p = {};
for (const x of s) {
  p[x.salle] = x.nom;
}
console.log(p.R1);`, vars: { s: [{ nom: 'Trilobite', salle: 'R1' }, { nom: 'Aigle', salle: 'R2' }, { nom: 'Ammonite', salle: 'R1' }] }, options: ['Ammonite', 'Trilobite', 'Aigle', 'Trilobite, Ammonite'] },
      { code: `const p = {};
for (const x of s) {
  p[x.salle] ??= [];
  p[x.salle].push(x.nom);
}
console.log(Object.keys(p).length);`, vars: { s: [{ nom: 'Trilobite', salle: 'R1' }, { nom: 'Aigle', salle: 'R2' }, { nom: 'Ammonite', salle: 'R1' }] }, options: ['2', '3', '1', '4'] },
      { code: `const n = {};
for (const x of s) {
  n[x.classe] = (n[x.classe] ?? 0) + 1;
}
console.log(n.Fossiles);`, vars: { s: [{ classe: 'Fossiles' }, { classe: 'Oiseaux' }, { classe: 'Fossiles' }, { classe: 'Fossiles' }] }, options: ['3', '1', '4', '2'] },
      { code: `const g = [];
for (let l = 0; l < 2; l++) {
  g.push([]);
  for (let c = 0; c < 3; c++) {
    g[l].push(l * 10 + c);
  }
}
console.log(g[1][2]);`, options: ['12', '21', '3', '2'] },
      { code: `const t = [5, 2, 8];
t.sort();
console.log(t[0]);`, options: ['2', '5', '8', '1'] },
      { code: `const t = [5, 2, 8];
t.sort((a, b) => b - a);
console.log(t.join(" "));`, options: ['8 5 2', '2 5 8', '5 2 8', '8 2 5'] },
      { code: `const t = [10, 9, 1];
t.sort();
console.log(t.join(" "));`, options: ['1 10 9', '1 9 10', '10 9 1', '9 10 1'] },
      { code: `e.sort((a, b) => b.note - a.note);
console.log(e[0].nom);`, vars: { e: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] }, options: ['Inès', 'Tom', 'Léa', '17'] },
      { code: `const t = [3, 1, 2];
const r = t.sort();
console.log(r === t);`, options: ['true', 'false', '[ 1, 2, 3 ]', 'undefined'] },
      { code: `const t = [3, 1, 2];
t.reverse();
console.log(t);`, options: ['[ 2, 1, 3 ]', '[ 3, 2, 1 ]', '[ 1, 2, 3 ]', '[ 3, 1, 2 ]'] },
      { code: `const e = [];
e.push({ nom: "Léa" });
e.push({ nom: "Tom" });
console.log(e.length + e[1].nom);`, options: ['2Tom', '1Tom', '2Léa', '4Tom'] }
    ]
  });
})(window.JPPContent);
