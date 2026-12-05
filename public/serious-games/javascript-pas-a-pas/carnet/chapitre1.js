/* JavaScript pas à pas — the notebook, chapter 1 « Afficher et calculer »: one fiche per notion of the
   chapter and the functions and methods it introduces (content.js, « Mon carnet »). */
(function (C) {
  'use strict';

  C.fiche({
    notion: 'log',
    rule: 'console.log("texte");\nconsole.log("une", "ligne", 3);',
    points: [
      '`console.log(…)` affiche ce qui est entre ses parenthèses ; un texte s\'écrit **entre guillemets**.',
      'Chaque `console.log` écrit **une ligne** ; plusieurs valeurs séparées par des virgules s\'écrivent sur la même ligne, avec une espace entre elles.',
      'Les instructions s\'exécutent l\'une après l\'autre, de haut en bas, et se terminent par un point-virgule.',
      'JavaScript distingue les majuscules : `console.log`, jamais `Console.log`.'
    ],
    example: 'console.log("Bienvenue au muséum !");\nconsole.log("Fossiles", "Oiseaux");\nconsole.log("Minéraux\\nPoissons");',
    traps: [
      'Un texte sans guillemets est pris pour une variable : `console.log(Bonjour);` donne « Bonjour is not defined ».',
      'Une parenthèse oubliée : « missing ) after argument list ». Compte les parenthèses ouvertes et fermées.'
    ],
    fns: ['console.log']
  });

  C.fiche({
    notion: 'variables',
    rule: 'let nom = valeur;   // une variable qui peut changer\nnom = autreValeur;  // sans let\nconst TVA = 1.2;    // une valeur fixe',
    points: [
      'Une variable est une boîte qui porte un nom ; on la **déclare une seule fois**, avec `let` ou `const`.',
      '`=` **range** la valeur de droite dans la boîte de gauche. Un texte s\'écrit entre guillemets, un nombre tel quel.',
      'Pour changer la valeur, on écrit `nom = …;` **sans** `let`. Une constante (`const`) ne change plus.',
      '`let auteur = prenom;` copie la valeur une fois : changer `prenom` ensuite ne touche pas `auteur`.'
    ],
    example: 'let prenom = "Léa";\nlet age = 17;\nage = 18;\nconst TVA = 1.2;\nconsole.log(prenom, age, TVA);',
    traps: [
      'Déclarer deux fois : `let age = 17;` puis `let age = 18;` donne « Identifier \'age\' has already been declared ». La deuxième fois, écris `age = 18;`.',
      'Changer une constante : « Assignment to constant variable ». Déclare-la avec `let` si elle doit changer.',
      'Recopier la valeur au lieu de la variable : `console.log("Léa")` ne marche qu\'avec Léa, `console.log(prenom)` marche avec tous les prénoms.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'calculs',
    rule: 'let total = prix * quantite;      // + - * /\nlet reste = a % b;                // le reste de la division\nlet entier = Math.floor(a / b);   // la partie entière\nconsole.log(nombre.toFixed(2));   // 2 décimales, pour l\'affichage',
    points: [
      '`*` et `/` passent **avant** `+` et `-` ; les parenthèses passent avant tout : `2 + 3 * 4` vaut 14, `(2 + 3) * 4` vaut 20.',
      '`/` donne le résultat exact, avec ses décimales : `7 / 2` vaut `3.5` (un point, pas une virgule).',
      '`Math.floor(a / b)` garde la partie entière, `a % b` le reste : 135 minutes, c\'est `Math.floor(135 / 60)`, 2 h, et `135 % 60`, 15 min.',
      '`Math.round(x)` arrondit à l\'entier ; `x.toFixed(2)` écrit x avec exactement 2 décimales.'
    ],
    example: 'let minutes = 135;\nconsole.log(Math.floor(minutes / 60));\nconsole.log(minutes % 60);\nconsole.log((12 + 16) / 2);\nconsole.log((10 / 3).toFixed(2));',
    traps: [
      'Une moyenne sans parenthèses : `a + b / 2` ne divise que `b`. Écris `(a + b) / 2`.',
      'Pour compter des semaines complètes, ni `jours / 7` (des décimales) ni `Math.round(jours / 7)` (qui arrondit parfois au-dessus) : c\'est `Math.floor(jours / 7)`.',
      '`0.1 + 0.2` affiche `0.30000000000000004` : pour un prix, `toFixed(2)`.'
    ],
    fns: ['Math.floor', 'Math.round', 'toFixed']
  });

  C.fiche({
    notion: 'concat',
    rule: 'console.log("Bonjour " + prenom + " !");\nconsole.log(`Bonjour ${prenom}, ${age} ans`);',
    points: [
      'Entre deux textes, `+` **colle** ; entre deux nombres, il additionne.',
      'Dès qu\'un texte est à gauche, `+` colle : `"2" + 3` donne `"23"`, `"Total : " + 5 + 7` donne « Total : 57 ».',
      'Un gabarit s\'écrit entre accents graves `` ` `` : ce qui est dans `${…}` est calculé puis mis à sa place.',
      'Les espaces font partie des textes : `"Bonjour" + prenom` donne « BonjourLéa ».'
    ],
    example: 'let prenom = "Léa";\nlet age = 17;\nconsole.log(prenom + " a " + age + " ans.");\nconsole.log("Total : " + (5 + 7));\nconsole.log(`Dans 3 ans : ${age + 3} ans`);',
    traps: [
      'Un calcul collé à un texte : `"Total : " + a + b` colle a puis b. Mets le calcul entre parenthèses, ou dans un gabarit.',
      'Entre guillemets ordinaires, `${prenom}` n\'est pas remplacé : il faut des accents graves.',
      'Un nombre écrit entre guillemets est un texte : `"3" + 2` donne `"32"`.'
    ],
    fns: []
  });

  C.fn({
    name: 'console.log',
    notion: 'log',
    sig: 'console.log(valeur1, valeur2, …)',
    does: 'Affiche ses valeurs sur une ligne, séparées par une espace. Un texte s\'affiche tel quel, un tableau ou un objet sous la forme `[ 1, 2 ]` ou `{ nom: \'Léa\' }`.',
    example: 'console.log("Bonjour");\nconsole.log("Prix :", 12, "€");\nconsole.log([1, 2, 3]);',
    note: 'Elle ne renvoie rien (`undefined`) : elle affiche, c\'est tout.'
  });

  C.fn({
    name: 'Math.floor',
    notion: 'calculs',
    sig: 'Math.floor(nombre)',
    does: 'Renvoie l\'entier juste en dessous : la partie après la virgule est enlevée, sans arrondir.',
    example: 'console.log(Math.floor(17 / 5));\nconsole.log(Math.floor(135 / 60));\nconsole.log(Math.floor(2.99));',
    note: '`Math.floor(59 / 60)` vaut 0 : le résultat n\'est jamais arrondi au-dessus. Le reste, lui, se calcule avec `%`.'
  });

  C.fn({
    name: 'Math.round',
    notion: 'calculs',
    sig: 'Math.round(nombre)',
    does: 'Renvoie l\'entier le plus proche ; un nombre qui finit par .5 est arrondi au-dessus.',
    example: 'console.log(Math.round(2.4));\nconsole.log(Math.round(2.5));\nconsole.log(Math.round(9.99 * 1.2));',
    note: 'Pour compter des semaines complètes, `Math.round(6 / 7)` vaut 1 alors qu\'il n\'y en a aucune : utilise `Math.floor`.'
  });

  C.fn({
    name: 'toFixed',
    notion: 'calculs',
    sig: 'nombre.toFixed(decimales)',
    does: 'Renvoie le nombre écrit avec exactement ce nombre de décimales, arrondi, sous forme de **texte**.',
    example: 'console.log((2.456).toFixed(2));\nconsole.log((12).toFixed(2));\nconsole.log((0.1 + 0.2).toFixed(1));',
    note: 'Le résultat est un texte : `(1.5).toFixed(1) + 1` donne « 1.51 ». Utilise toFixed au moment d\'afficher, pas pour calculer.'
  });
})(window.JPPContent);
