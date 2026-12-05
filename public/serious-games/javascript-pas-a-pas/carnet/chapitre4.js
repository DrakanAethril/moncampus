/* JavaScript pas à pas — the notebook, chapter 4 « Tableaux et objets »: one fiche per notion of the chapter
   and the functions and methods it introduces (content.js, « Mon carnet »). */
(function (C) {
  'use strict';

  C.fiche({
    notion: 'tableau',
    rule: 'const t = [valeur, valeur, valeur];\nconsole.log(t[0]);             // la première case\nconsole.log(t.length);         // le nombre de cases\nconsole.log(t[t.length - 1]);  // la dernière case',
    points: [
      'Un tableau range plusieurs valeurs dans des **cases numérotées** ; le numéro s\'écrit entre crochets : `notes[1]`.',
      '**La première case est la case 0.** Avec 3 cases, les numéros vont de 0 à 2.',
      '`notes.length` donne le **nombre de cases** (sans parenthèses) ; la dernière est donc `notes[notes.length - 1]`, quelle que soit la longueur du tableau.',
      '`console.log(notes)` affiche le tableau entier : `[ 12, 8, 15 ]`.'
    ],
    example: 'const notes = [12, 8, 15];\nconsole.log("Première : " + notes[0]);\nconsole.log("Nombre : " + notes.length);\nconsole.log("Dernière : " + notes[notes.length - 1]);\nconsole.log(notes);',
    traps: [
      '`notes[1]` est la **deuxième** valeur, pas la première : on compte à partir de 0.',
      '`notes[notes.length]` lit une case de trop. JavaScript ne prévient pas : il donne `undefined`, et un calcul avec lui donne `NaN`. La dernière case est `notes.length - 1`.',
      '`notes.length()` : length n\'est pas une fonction, pas de parenthèses.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'parcourir',
    rule: 'for (let i = 0; i < t.length; i++) {\n  // t[i] : la case numéro i\n}\n\nfor (const valeur of t) {\n  // valeur : la case suivante, à chaque tour\n}',
    points: [
      'Avec `for`, `i` part de **0** et la boucle continue **tant que `i < t.length`** : le dernier tour lit la dernière case.',
      'Avec `for … of`, la variable déclarée avant `of` reçoit une case à chaque tour : autant de tours que de cases, aucune borne à écrire.',
      'Prends `for` avec i quand tu as besoin du **numéro** de case : l\'afficher, aller à l\'envers, ou lire la même case dans deux tableaux.',
      'Un tableau vide ne fait aucun tour.'
    ],
    example: 'const salles = ["R1", "R2", "R3"];\nfor (let i = 0; i < salles.length; i++) {\n  console.log("Case " + i + " : " + salles[i]);\n}\nfor (const s of salles) {\n  console.log(s);\n}',
    traps: [
      '`i <= t.length` fait un tour de trop, sur une case qui n\'existe pas : le dernier tour lit `undefined`. Écris `i < t.length`.',
      '`let i = 1` saute la première case : pars de `let i = 0`.',
      'À l\'envers : `for (let i = t.length - 1; i >= 0; i--)`. Partir de `t.length` lit une case de trop, et `i > 0` oublie la case 0.',
      '`for (const x in t)` sur un tableau donne les numéros de case, **en texte** (« 0 », « 1 »…) : pour les valeurs, c\'est `of`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'ajouter',
    rule: 'const t = [];           // un tableau vide\nt.push(valeur);         // ajoute une case à la fin\nt[numero] = valeur;     // remplace la case numero\nconst d = t.pop();      // retire la dernière case et la renvoie\n\nfor (let i = 0; i < t.length; i++) {\n  t[i] = valeur;        // écrit dans chaque case\n}',
    points: [
      '`t.push(valeur)` ajoute une case **à la fin**, quelle que soit la longueur du tableau ; `t.pop()` retire la dernière et la renvoie.',
      '`t[1] = valeur;` **remplace** la case 1 : une case se modifie comme une variable.',
      'Un tableau déclaré avec `const` se modifie : `const` interdit seulement de ranger un **autre** tableau dans la variable (`t = [1, 2];`).',
      'Dans `for (let v of t)`, `v` est une **copie** de la valeur. Pour modifier les cases, écris dans `t[i]` avec une boucle `for`.'
    ],
    example: 'const notes = [12, 8];\nnotes.push(15);\nnotes[0] = 13;\nfor (let i = 0; i < notes.length; i++) {\n  notes[i] = notes[i] + 1;\n}\nconsole.log(notes.length + " notes : " + notes.join(" "));\nconsole.log(notes.pop());\nconsole.log(notes);',
    traps: [
      '`t[3] = valeur;` pour « ajouter » ne marche que si le tableau a pile 3 cases : écris `t.push(valeur);`.',
      '`for (let n of notes) { n = n + 1; }` ne change rien à `notes` (`n++` non plus) : écris `notes[i] = notes[i] + 1;` dans un `for`.',
      '`notes = [];` sur un tableau déclaré avec `const` : « Assignment to constant variable ». Pour le vider, `let` à la déclaration.'
    ],
    fns: ['push', 'pop']
  });

  C.fiche({
    notion: 'totaliser',
    rule: 'let total = 0;\nfor (const v of t) {\n  total = total + v;\n}\nconst moyenne = total / t.length;\n\nlet max = t[0];\nfor (const v of t) {\n  if (v > max) {\n    max = v;\n  }\n}\nMath.max(...t)   // le plus grand, tout seul',
    points: [
      'Le total se prépare à 0 **avant** la boucle ; chaque tour y ajoute une case.',
      'La moyenne, c\'est le total divisé par `t.length` ; `toFixed(1)` l\'affiche avec une décimale.',
      'Pour le plus grand, pars de la **première case**, `let max = t[0]`, et remplace-le dès qu\'une case le dépasse. Pour le plus petit, même chose avec `<`.',
      '`Math.max(...t)` et `Math.min(...t)` font la même chose tout seuls : les trois points étalent le tableau en valeurs séparées.'
    ],
    example: 'const notes = [12, 8, 15, 10];\nlet total = 0;\nlet max = notes[0];\nfor (const n of notes) {\n  total = total + n;\n  if (n > max) {\n    max = n;\n  }\n}\nconsole.log("Total : " + total);\nconsole.log("Moyenne : " + (total / notes.length).toFixed(1));\nconsole.log("Plus grande : " + max + " = " + Math.max(...notes));',
    traps: [
      '`total = 0;` écrit **dans** la boucle repart de zéro à chaque tour : il ne reste que la dernière case. Et `let total = 0;` dans la boucle crée une variable qui n\'existe plus après elle.',
      'Tableau vide : `0 / 0` donne `NaN`, sans arrêter le programme. Teste `if (t.length === 0)` avant de diviser.',
      '`let max = 0` échoue quand toutes les valeurs sont négatives (-3, -8, -1) : il resterait 0, qui n\'est même pas dans le tableau. Pars de `t[0]`.',
      '`Math.max(t)` sans les trois points donne `NaN` ; `Math.max(...[])` donne `-Infinity`.'
    ],
    fns: ['Math.max', 'Math.min']
  });

  C.fiche({
    notion: 'filtrer',
    rule: 'const garde = [];\nfor (const v of t) {\n  if (condition) {\n    garde.push(v);\n  }\n}\nconsole.log(garde.join(", "));',
    points: [
      'On construit un **nouveau tableau** : vide **avant** la boucle, et chaque valeur qui passe le test y est ajoutée avec `push`.',
      'Après la boucle, il contient les valeurs gardées, dans leur ordre ; `length` dit combien sont passées.',
      '`liste.join(", ")` colle les valeurs en un seul texte, avec le séparateur **entre** elles seulement : rien au début, rien à la fin.'
    ],
    example: 'const notes = [14, 8, 10, 6, 17];\nconst admis = [];\nfor (const n of notes) {\n  if (n >= 10) {\n    admis.push(n);\n  }\n}\nconsole.log(admis.length + " admis : " + admis.join(", "));',
    traps: [
      'Le tableau préparé **dans** la boucle : `admis = [];` le vide à chaque tour, `const admis = [];` en crée un nouveau qui n\'existe plus après la boucle. Place-le avant.',
      '`join` d\'un tableau vide donne un texte vide : si la consigne demande un message (« Personne »), teste `liste.length === 0` avant.',
      '`console.log(liste)` affiche les crochets et les apostrophes, `[ \'Léa\', \'Tom\' ]` : pour un affichage lisible, `join`.'
    ],
    fns: ['push', 'join']
  });

  C.fiche({
    notion: 'chercher-tab',
    rule: 'let trouve = false;\nfor (const v of t) {\n  if (v === cherche) {\n    trouve = true;\n  }\n}\n\nt.includes(cherche)   // true ou false\nt.indexOf(cherche)    // numéro de case, ou -1',
    points: [
      'Le **drapeau** part à `false` avant la boucle et passe à `true` dès qu\'on trouve ; un drapeau levé ne se baisse plus.',
      'Pour la position du premier trouvé : `let pos = -1` (« pas trouvé ») avant une boucle `for`, puis `pos = i;` et `break`.',
      '`includes` dit si la valeur est dans le tableau ; `indexOf` donne le numéro de la **première** case qui la contient, ou **-1**.',
      'Les deux marchent aussi sur un texte : `"Trilobite".includes("lob")`.'
    ],
    example: 'const prenoms = ["Léa", "Tom", "Inès", "Tom"];\nif (prenoms.includes("Tom")) {\n  console.log("Tom est là");\n}\nconst pos = prenoms.indexOf("Léa");\nif (pos === -1) {\n  console.log("Pas de Léa");\n} else {\n  console.log("Léa est en case " + pos);\n}',
    traps: [
      'Pas de `else { trouve = false; }` dans la boucle : la case suivante, différente, baisserait le drapeau, et seule la dernière case compterait.',
      '`if (pos)` se trompe deux fois : 0, la première case, compte pour faux, et -1, « pas trouvé », pour vrai. Compare toujours avec `=== -1`.'
    ],
    fns: ['includes', 'indexOf']
  });

  C.fiche({
    notion: 'objet',
    rule: 'const o = { cle: valeur, autre: valeur };\nconsole.log(o.cle);       // lit la clé cle\nconsole.log(o["cle"]);    // pareil, avec des crochets\no.cle = valeur;           // remplace sa valeur\no.nouvelle = valeur;      // une clé nouvelle est créée\nconsole.log(o[variable]); // la clé est dans une variable',
    points: [
      'Chaque valeur porte un **nom**, sa clé : `nom: "Inès"` se lit « la clé nom vaut Inès ».',
      'Écrire une clé nouvelle la **crée** (à la fin de l\'objet) ; réécrire une clé qui existe **remplace** sa valeur. Une clé n\'existe qu\'une fois.',
      'Les crochets sont obligatoires quand la clé est dans une variable (`stock[salle]`) ou contient un accent ou une espace (`notes["Inès"]`).',
      '`console.log(o)` affiche l\'objet entier : `{ nom: \'Inès\', age: 17 }`. Un objet n\'a ni case 0 ni `length`.'
    ],
    example: 'const eleve = { nom: "Inès", age: 17 };\neleve.age = 18;\neleve.classe = "SIO1";\nconst cle = "nom";\nconsole.log(eleve[cle]);\nconsole.log(eleve["age"]);\nconsole.log(eleve);',
    traps: [
      '`specimen[nom]`, sans guillemets, cherche une **variable** nom : « nom is not defined ». Écris `specimen.nom` ou `specimen["nom"]`.',
      'Clé rangée dans une variable : `stock[salle]`. `stock.salle` chercherait une clé qui s\'appelle « salle », et donne `undefined`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'cle',
    rule: 'for (const cle in o) {\n  // cle : le nom, o[cle] : la valeur\n}\nfor (const [cle, valeur] of Object.entries(o)) { … }\nObject.keys(o).length       // le nombre de clés\n\nif (cle in o) { … }         // la clé existe\nconsole.log(o[cle] ?? 0);   // sa valeur, ou 0 si elle n\'existe pas',
    points: [
      '`for (const cle in o)` donne une clé à chaque tour ; la valeur se lit `o[cle]`.',
      '`Object.keys(o)` donne le tableau des clés, `Object.entries(o)` celui des paires `[clé, valeur]`, que `for … of` sépare avec `[cle, valeur]`.',
      'Lire une clé absente donne `undefined`, sans erreur ni message ; un calcul avec elle donne `NaN`.',
      '`cle in o` vaut `true` si la clé existe ; `o[cle] ?? 0` donne sa valeur, ou 0 si elle n\'existe pas.'
    ],
    example: 'const notes = { "Léa": 14, Tom: 9 };\nfor (const nom in notes) {\n  console.log(nom + " : " + notes[nom]);\n}\nconsole.log(Object.keys(notes).length + " élèves");\nif (!("Hugo" in notes)) {\n  console.log("Pas de note pour Hugo");\n}\nconsole.log("Hugo : " + (notes.Hugo ?? 0));',
    traps: [
      'Un objet n\'a pas de `length` : `for (let i = 0; i < o.length; i++)` ne fait aucun tour, sans message. Parcours-le avec `for … in`.',
      '`??` n\'ajoute pas de clé : après `notes.Hugo ?? 0`, l\'objet n\'a toujours pas de clé Hugo.',
      'Dans un texte assemblé avec `+`, mets `??` entre parenthèses : `"Hugo : " + (notes.Hugo ?? 0)`.',
      'Dans `for (let [nom, note] of Object.entries(notes))`, `note` est une copie : pour changer la valeur, écris `notes[nom] = …`.'
    ],
    fns: ['Object.keys', 'Object.entries']
  });

  C.fiche({
    notion: 'occurrences',
    rule: 'const compte = {};\nfor (const v of t) {\n  compte[v] = (compte[v] ?? 0) + 1;\n}\nfor (const v in compte) {\n  console.log(v + " : " + compte[v]);\n}',
    points: [
      'La **clé** est la valeur rencontrée, sa **valeur** est son compteur.',
      'Au premier passage, la clé n\'existe pas : `?? 0` part de 0 et la clé est créée à 1. Ensuite elle passe à 2, 3…',
      'À la fin, une clé par valeur différente, dans l\'ordre de première apparition : `Object.keys(compte).length` dit combien de valeurs différentes.',
      'Le plus fréquent : parcours `compte` et garde le plus grand compteur, avec sa clé.'
    ],
    example: 'const votes = ["Zoo", "Grottes", "Zoo", "Muséum", "Zoo"];\nconst compte = {};\nfor (const v of votes) {\n  compte[v] = (compte[v] ?? 0) + 1;\n}\nfor (const lieu in compte) {\n  console.log(lieu + " : " + compte[lieu]);\n}\nconsole.log(Object.keys(compte).length + " lieux différents");',
    traps: [
      '`compte[v] = compte[v] + 1;` sans `??` lit `undefined` au premier passage : `undefined + 1` donne `NaN`, et le compteur ne s\'en remet pas.',
      'Les parenthèses comptent : `compte[v] ?? 0 + 1` ajoute 1 au 0 seulement, et chaque compteur reste bloqué à 1. Écris `(compte[v] ?? 0) + 1`.',
      'Des clés qui sont des nombres entiers (des notes, des années) ne gardent pas l\'ordre d\'apparition : JavaScript les range dans l\'ordre croissant.',
      'En cas d\'ex æquo pour le plus fréquent, `>` garde le premier rencontré, `>=` le dernier.'
    ],
    fns: ['Object.keys']
  });

  C.fn({
    name: 'push',
    notion: 'ajouter',
    sig: 'tableau.push(valeur)',
    does: 'Ajoute la valeur dans une nouvelle case, à la fin du tableau, et renvoie la nouvelle longueur. Le tableau lui-même est modifié.',
    example: 'const salles = ["R1", "R2"];\nsalles.push("R3");\nconsole.log(salles);\nconsole.log(salles.length);',
    note: 'Marche aussi sur un tableau déclaré avec `const` : on modifie son contenu, pas la variable.'
  });

  C.fn({
    name: 'pop',
    notion: 'ajouter',
    sig: 'tableau.pop()',
    does: 'Retire la dernière case du tableau et renvoie sa valeur ; `undefined` si le tableau est vide.',
    example: 'const notes = [12, 8, 15];\nconst derniere = notes.pop();\nconsole.log(derniere);\nconsole.log(notes);',
    note: 'pop modifie le tableau : appelée deux fois, elle retire deux cases.'
  });

  C.fn({
    name: 'Math.max',
    notion: 'totaliser',
    sig: 'Math.max(...tableau)',
    does: 'Renvoie la plus grande des valeurs qu\'on lui donne. Avec un tableau, les trois points `...` l\'étalent en valeurs séparées.',
    example: 'console.log(Math.max(12, 8, 15));\nconst temperatures = [-3, -8, -1];\nconsole.log(Math.max(...temperatures));',
    note: 'Sans les trois points, `Math.max(temperatures)` donne `NaN` ; avec un tableau vide, `-Infinity`.'
  });

  C.fn({
    name: 'Math.min',
    notion: 'totaliser',
    sig: 'Math.min(...tableau)',
    does: 'Renvoie la plus petite des valeurs qu\'on lui donne. Avec un tableau, les trois points `...` l\'étalent en valeurs séparées.',
    example: 'console.log(Math.min(12, 8, 15));\nconst valeurs = [450, 120, 800];\nconsole.log(Math.min(...valeurs));',
    note: 'Avec un tableau vide, `Math.min(...[])` donne `Infinity` : teste `length` avant.'
  });

  C.fn({
    name: 'join',
    notion: 'filtrer',
    sig: 'tableau.join(separateur)',
    does: 'Renvoie un seul texte : les valeurs du tableau collées dans l\'ordre, avec le séparateur entre elles (rien au début, rien à la fin).',
    example: 'console.log(["Léa", "Tom", "Inès"].join(", "));\nconsole.log([14, 10, 17].join(" / "));',
    note: 'Un tableau vide donne un texte vide : si un message est attendu, teste `tableau.length === 0` avant.'
  });

  C.fn({
    name: 'includes',
    notion: 'chercher-tab',
    sig: 'tableau.includes(valeur) · texte.includes(morceau)',
    does: 'Renvoie `true` si la valeur est dans une des cases du tableau, `false` sinon. Sur un texte, dit si le morceau s\'y trouve.',
    example: 'const salles = ["R1", "R2", "R3"];\nconsole.log(salles.includes("R2"));\nconsole.log(salles.includes("R9"));\nconsole.log("Trilobite".includes("lob"));',
    note: 'Elle compare comme `===` : `[1, 2].includes("1")` vaut `false`, le texte « 1 » n\'est pas le nombre 1.'
  });

  C.fn({
    name: 'indexOf',
    notion: 'chercher-tab',
    sig: 'tableau.indexOf(valeur)',
    does: 'Renvoie le numéro de la première case qui contient la valeur, ou -1 si elle n\'y est pas. Marche aussi sur un texte.',
    example: 'const prenoms = ["Léa", "Tom", "Inès"];\nconst pos = prenoms.indexOf("Léa");\nif (pos === -1) {\n  console.log("Absente");\n} else {\n  console.log("Case " + pos);\n}',
    note: 'La première case porte le numéro 0, qui compte pour faux dans un `if` : teste toujours `pos === -1`, jamais `if (pos)`.'
  });

  C.fn({
    name: 'Object.keys',
    notion: 'cle',
    sig: 'Object.keys(objet)',
    does: 'Renvoie le tableau des clés de l\'objet, dans leur ordre. `Object.keys(objet).length` est le nombre de clés.',
    example: 'const notes = { "Léa": 14, Tom: 9 };\nconsole.log(Object.keys(notes));\nconsole.log(Object.keys(notes).length);',
    note: 'Un objet n\'a pas de `length` à lui : c\'est le tableau des clés qui en a un.'
  });

  C.fn({
    name: 'Object.entries',
    notion: 'cle',
    sig: 'Object.entries(objet)',
    does: 'Renvoie le tableau des paires `[clé, valeur]` de l\'objet. `for (const [cle, valeur] of Object.entries(objet))` les parcourt en les séparant.',
    example: 'const stock = { R1: 12, R2: 30 };\nfor (const [salle, n] of Object.entries(stock)) {\n  console.log(salle + " : " + n);\n}',
    note: 'La valeur reçue est une copie : pour changer l\'objet, écris `objet[cle] = …`.'
  });
})(window.JPPContent);
