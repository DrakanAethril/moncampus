/* JavaScript pas à pas — the notebook, chapter 5 « Grilles et tableaux d'objets »: one fiche per notion of
   the chapter and the methods it introduces (content.js, « Mon carnet »). */
(function (C) {
  'use strict';

  C.fiche({
    notion: 'grille',
    rule: 'const g = [\n  [case, case, case],  // ligne 0\n  [case, case, case]   // ligne 1\n];\nconsole.log(g[ligne][colonne]);',
    points: [
      'Une grille est un **tableau de tableaux** : chaque case du grand tableau est une ligne.',
      '`g[1]` est toute la ligne 1 ; `g[1][2]` est la case 2 de cette ligne. Les deux numéros commencent à **0**.',
      '`g.length` compte les **lignes**, `g[0].length` les **colonnes**. La case en bas à droite : `g[g.length - 1][g[0].length - 1]`.'
    ],
    example: 'const edt = [\n  ["Maths", "Anglais", "JS"],\n  ["SQL", "Sport", "Réseau"]\n];\nconsole.log(edt[1][0]);\nconsole.log(`${edt.length} lignes, ${edt[0].length} colonnes`);',
    traps: [
      '**Ligne d\'abord, colonne ensuite** : `edt[1][0]` (mardi, 1er créneau) n\'est pas `edt[0][1]` (lundi, 2e créneau). Teste sur une grille qui n\'est pas carrée, l\'erreur s\'y voit tout de suite.',
      'Une ligne qui n\'existe pas vaut `undefined` : `edt[2][0]` sur une grille de 2 lignes arrête le programme, « Cannot read properties of undefined (reading \'0\') ».',
      '`g.length` ne compte pas les colonnes : pour elles, compte les cases d\'une ligne, `g[0].length`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'parcours2d',
    rule: 'for (let l = 0; l < g.length; l++) {\n  for (let c = 0; c < g[l].length; c++) {\n    // la case g[l][c]\n  }\n}\n\nfor (const ligne of g) {\n  for (const valeur of ligne) {\n    // la case valeur\n  }\n}',
    points: [
      'Deux boucles **l\'une dans l\'autre** : celle des lignes à l\'extérieur, celle des cases de la ligne à l\'intérieur.',
      'La boucle intérieure fait **tous ses tours** à chaque tour de l\'extérieure : 2 lignes de 5 cases, 10 passages.',
      'Un total de **toute la grille** se prépare avant les deux boucles et s\'affiche après les deux.',
      'Un total **par ligne** se remet à 0 au début de la boucle des lignes et s\'affiche après la boucle intérieure. Pour afficher une ligne entière : `ligne.join(" ")`.'
    ],
    example: 'let total = 0;\nfor (const ligne of g) {\n  let somme = 0;\n  for (const valeur of ligne) {\n    somme = somme + valeur;\n    total = total + valeur;\n  }\n  console.log(somme);\n}\nconsole.log(`Total : ${total}`);',
    vars: { g: [[2, 4, 6], [1, 1, 1]] },
    traps: [
      'La boucle des colonnes s\'arrête à `g[l].length`, pas à `g.length` : sur une grille de 2 lignes et 5 colonnes, il manquerait 3 colonnes.',
      '`let somme = 0;` placé avant les deux boucles : la ligne 1 s\'ajoute au total de la ligne 0. Remets-le à 0 **dans** la boucle des lignes.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'enregistrements',
    rule: 'const eleves = [\n  { nom: valeur, note: valeur },  // objet 0\n  { nom: valeur, note: valeur }   // objet 1\n];\nconsole.log(eleves[i].nom);\n\nfor (const e of eleves) {\n  console.log(e.nom);\n}',
    points: [
      'Un tableau d\'objets : une case par élève, **un objet entier** dans chaque case.',
      'Le crochet est un **numéro** (quel objet, à partir de 0), le point une **propriété** (quelle information) : `eleves[1].nom`.',
      'Dans `for (const e of eleves)`, `e` reçoit **un objet entier** à chaque tour : `e.note` remplace `eleves[i].note`.'
    ],
    example: 'const eleves = [\n  { nom: "Léa", note: 14 },\n  { nom: "Tom", note: 9 }\n];\nconsole.log(eleves[1].nom);\nfor (const e of eleves) {\n  console.log(`${e.nom} : ${e.note}`);\n}',
    traps: [
      'Un objet collé à un texte devient « [object Object] » : choisis une propriété, `"Élève : " + e.nom`.',
      '`e[nom]` sans guillemets : JavaScript cherche une **variable** nom, « nom is not defined ». Écris `e.nom` (ou `e["nom"]`).',
      '`eleves.note` vaut `undefined` : le tableau n\'a que des cases 0, 1, 2… La propriété `note` est dans chaque objet.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'filtrer2d',
    rule: 'let total = 0;\nlet n = 0;\nfor (const o of objets) {\n  if (o.critere === valeur) {\n    total = total + o.nombre;\n    n++;\n  }\n}\nif (n === 0) {\n  console.log("Aucun");\n} else {\n  console.log((total / n).toFixed(1));\n}',
    points: [
      'Le `if` teste **une propriété de l\'objet** (`s.salle`), jamais l\'objet entier `s`.',
      'Le total et le compteur se préparent **avant** la boucle et se lisent **après**.',
      'La moyenne se divise par `n`, le nombre d\'objets **gardés**, pas par `specimens.length`, qui compte toute la collection.'
    ],
    example: 'let total = 0;\nlet n = 0;\nfor (const s of specimens) {\n  if (s.salle === "R1") {\n    total = total + s.valeur;\n    n++;\n  }\n}\nconsole.log(`${n} spécimens, moyenne ${(total / n).toFixed(1)}`);',
    vars: { specimens: [{ nom: 'Trilobite', salle: 'R1', valeur: 800 }, { nom: 'Loup gris', salle: 'R3', valeur: 2500 }, { nom: 'Ammonite', salle: 'R1', valeur: 450 }] },
    traps: [
      'Un `else` dans la boucle affiche « Aucun » à chaque objet écarté : décide « Aucun » **après** la boucle, avec `n === 0`.',
      'Si aucun objet n\'est gardé, `total / n` calcule `0 / 0` : JavaScript ne s\'arrête pas, il affiche `NaN`. Teste `n === 0` d\'abord.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'meilleur',
    rule: 'let meilleur = objets[0];\nfor (const o of objets) {\n  if (o.nombre > meilleur.nombre) {\n    meilleur = o;\n  }\n}\nconsole.log(meilleur.nom);',
    points: [
      'On **compare une propriété** (`e.note > meilleur.note`) mais on **garde tout l\'objet** (`meilleur = e`) : après la boucle, on a le nom et la note.',
      'On part du **premier objet**, `eleves[0]`. Si le tableau peut être vide, teste `eleves.length === 0` d\'abord : sinon `meilleur` vaut `undefined` et `meilleur.nom` arrête le programme.',
      'On peut aussi garder le **numéro** du meilleur, `iMax`, et comparer `eleves[i].note` à `eleves[iMax].note`.',
      'Ex æquo : avec `>`, **le premier** du tableau reste ; avec `>=`, c\'est le dernier.'
    ],
    example: 'let meilleur = eleves[0];\nfor (const e of eleves) {\n  if (e.note > meilleur.note) {\n    meilleur = e;\n  }\n}\nconsole.log(`${meilleur.nom} : ${meilleur.note}`);',
    vars: { eleves: [{ nom: 'Léa', note: 12 }, { nom: 'Tom', note: 16 }, { nom: 'Zoé', note: 16 }] },
    traps: [
      'Garder seulement la note (`max = e.note`) perd le nom : garde l\'objet entier, ou son numéro.',
      'Partir d\'un faux objet à 0 : si on cherche le pire, ou si toutes les notes valent 0, il gagne. Pars de `eleves[0]`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'cletableau',
    rule: 'const classe = [\n  { nom: valeur, notes: [note, note, note] },\n  { nom: valeur, notes: [note, note] }\n];\nconsole.log(classe[i].notes[j]);\n\nfor (const e of classe) {\n  for (const n of e.notes) {\n    // une note de cet élève\n  }\n}',
    points: [
      'Une propriété d\'un objet peut contenir un **tableau** : `e.notes` est le tableau, `e.notes[1]` une de ses notes, `e.notes.length` leur nombre.',
      'Trois étages se lisent **de gauche à droite**, une boîte après l\'autre : `classe[1]` l\'objet, `.notes` son tableau, `[0]` la première note.',
      'La moyenne d\'un élève : une boucle sur `e.notes` dont le total repart de 0 **pour chaque élève**, divisé par `e.notes.length`.'
    ],
    example: 'console.log(classe[1].notes[0]);\nfor (const e of classe) {\n  if (e.notes.length === 0) {\n    console.log(`${e.nom} : pas de note`);\n  } else {\n    let total = 0;\n    for (const n of e.notes) {\n      total = total + n;\n    }\n    console.log(`${e.nom} : ${(total / e.notes.length).toFixed(1)}`);\n  }\n}',
    vars: { classe: [{ nom: 'Léa', notes: [12, 15, 9] }, { nom: 'Tom', notes: [8, 14] }, { nom: 'Inès', notes: [] }] },
    traps: [
      'On divise par `e.notes.length`, les notes **de cet élève** : ni `classe.length` (les élèves), ni `e.length` (un objet n\'a pas de `length` : `undefined`, et le calcul donne `NaN`).',
      'Un tableau peut être **vide** : `e.notes.length` vaut 0, et `0 / 0` donne `NaN`. Teste-le d\'abord.',
      '`Math.max(...e.notes)` sur un tableau vide donne `-Infinity`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'regrouper',
    rule: 'const parGroupe = {};\nconst nb = {};\nfor (const o of objets) {\n  parGroupe[o.groupe] ??= [];          // un tableau vide, la première fois\n  parGroupe[o.groupe].push(o.nom);      // ranger au bout\n  nb[o.groupe] = (nb[o.groupe] ?? 0) + 1;  // compter\n}\nfor (const groupe in parGroupe) {\n  console.log(`${groupe} : ${parGroupe[groupe].join(", ")}`);\n}',
    points: [
      'Les **propriétés** du résultat sont les groupes (les salles), les valeurs des tableaux de noms ou des nombres.',
      '`parSalle[s.salle] ??= [];` crée le tableau d\'une salle la première fois qu\'elle apparaît (quand il vaut `undefined`) ; `parSalle[s.salle].push(s.nom);` range le nom au bout.',
      'Pour compter ou additionner : `nb[k] = (nb[k] ?? 0) + 1;`. `?? 0` part de 0 quand le groupe n\'existe pas encore.',
      'Les groupes apparaissent dans l\'ordre où on les rencontre ; `Object.keys(parSalle).length` compte les groupes, `parSalle[salle].length` les objets d\'un groupe.'
    ],
    example: 'const parSalle = {};\nfor (const s of specimens) {\n  parSalle[s.salle] ??= [];\n  parSalle[s.salle].push(s.nom);\n}\nfor (const salle in parSalle) {\n  console.log(`${salle} : ${parSalle[salle].join(", ")}`);\n}',
    vars: { specimens: [{ nom: 'Trilobite', salle: 'R1' }, { nom: 'Loup gris', salle: 'R3' }, { nom: 'Ammonite', salle: 'R1' }] },
    traps: [
      '`parSalle[s.salle] = s.nom;` **remplace** la valeur : il ne reste que le dernier nom de chaque salle.',
      'Sans `??= []`, la première salle n\'a pas encore de tableau : « Cannot read properties of undefined (reading \'push\') ».',
      '`nb[k] + 1` sans `?? 0` : la première fois, `nb[k]` vaut `undefined`, et `undefined + 1` donne `NaN`.',
      'On ne crée pas les groupes à la main : on ne sait pas d\'avance lesquels existent.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'construire',
    rule: 'const g = [];\nfor (let l = 0; l < nbLignes; l++) {\n  const ligne = [];               // un tableau neuf à chaque tour\n  for (let c = 0; c < nbColonnes; c++) {\n    ligne.push(valeur);\n  }\n  g.push(ligne);\n}\n\nconst objets = [];\nfor (let i = 0; i < noms.length; i++) {\n  objets.push({ nom: noms[i], note: notes[i] });\n}',
    points: [
      'Une grille se construit **une ligne à la fois** : une ligne vide, remplie par la boucle intérieure, puis rangée dans la grille avec `g.push(ligne);`.',
      '`const ligne = [];` se place **au début de la boucle des lignes** : chaque tour crée un tableau neuf.',
      'Deux tableaux dans le même ordre s\'assemblent en objets : le même `i` lit `noms[i]` et `notes[i]`, et `eleves.push({ … })` ajoute un objet entier.',
      '`{ nom, note }` est un raccourci pour `{ nom: nom, note: note }`, quand des variables portent déjà ces noms.'
    ],
    example: 'const g = [];\nfor (let l = 0; l < nl; l++) {\n  const ligne = [];\n  for (let c = 0; c < nc; c++) {\n    ligne.push((l + 1) * (c + 1));\n  }\n  g.push(ligne);\n}\nconsole.log(`${g.length} lignes`);\nconsole.log(g[1].join(" "));',
    vars: { nl: 2, nc: 5 },
    traps: [
      '`const ligne = [];` placé avant les deux boucles : il n\'y a qu\'**un seul** tableau, rangé plusieurs fois dans la grille (`push` ne recopie pas). Toutes les lignes sont le même tableau.',
      '`g[l][c] = …` sur une grille vide : `g[l]` vaut `undefined`, il faut d\'abord créer la ligne.',
      '`eleves.nom = noms[i];` colle une propriété sur le tableau sans ajouter de case : le tableau reste vide, sans la moindre erreur. Écris `eleves.push({ nom: …, note: … });`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'trier',
    rule: 'noms.sort();                            // des textes : ordre alphabétique\nnotes.sort((a, b) => a - b);            // des nombres, croissant\nnotes.sort((a, b) => b - a);            // des nombres, décroissant\neleves.sort((a, b) => a.note - b.note); // des objets, par note\neleves.sort((a, b) => (a.nom < b.nom ? -1 : 1));  // par nom\nt.reverse();                            // retourner le tableau',
    points: [
      '`sort` **modifie le tableau lui-même** (et le renvoie : `const tri = t.sort();` donne un deuxième nom au même tableau, pas une copie).',
      'Sans formule, `sort()` compare **comme du texte** : très bien pour des noms, faux pour des nombres.',
      'La formule de comparaison reçoit deux éléments `a` et `b` : négatif, `a` passe devant ; positif, `b` passe devant ; 0, ils gardent leur ordre. `a - b` trie en croissant, `b - a` en décroissant.',
      '`reverse()` retourne le tableau : ce n\'est pas un tri, mais après un tri croissant il donne l\'ordre décroissant.'
    ],
    example: 'eleves.sort((a, b) => b.note - a.note);\nfor (const e of eleves) {\n  console.log(`${e.nom} : ${e.note}`);\n}',
    vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 9 }, { nom: 'Inès', note: 17 }] },
    traps: [
      '`[10, 9, 1].sort()` donne `[ 1, 10, 9 ]` : le texte "10" passe avant le texte "9". Pour des nombres, toujours la formule `(a, b) => a - b`.',
      'Pour des textes, les majuscules passent avant les minuscules, et les lettres accentuées après le z.',
      'Dans la formule, `a` en premier trie en croissant : pour le décroissant, mets `b` en premier.'
    ],
    fns: ['sort', 'reverse']
  });

  C.fn({
    name: 'sort',
    notion: 'trier',
    sig: 'tableau.sort()  ·  tableau.sort((a, b) => a - b)',
    does: 'Trie le tableau **lui-même**, et le renvoie. Sans formule, compare les éléments comme du texte ; avec une formule de comparaison, `a - b` trie des nombres en croissant, `b - a` en décroissant, `a.note - b.note` des objets par note.',
    example: 'const notes = [14, 9, 17, 10];\nnotes.sort();\nconsole.log(notes);\nnotes.sort((a, b) => a - b);\nconsole.log(notes);',
    note: 'Sans formule, des nombres sont triés comme du texte : `[10, 9, 1].sort()` donne `[ 1, 10, 9 ]`.'
  });

  C.fn({
    name: 'reverse',
    notion: 'trier',
    sig: 'tableau.reverse()',
    does: 'Retourne le tableau **lui-même** : le dernier élément devient le premier. Renvoie le tableau.',
    example: 'const t = [3, 1, 2];\nt.reverse();\nconsole.log(t);\nt.sort((a, b) => a - b);\nt.reverse();\nconsole.log(t);',
    note: 'Ce n\'est pas un tri : `[3, 1, 2].reverse()` donne `[ 2, 1, 3 ]`. Pour l\'ordre décroissant, trie d\'abord, ou utilise `(a, b) => b - a`.'
  });
})(window.JPPContent);
