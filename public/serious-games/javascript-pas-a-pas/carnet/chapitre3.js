/* JavaScript pas à pas — the notebook, chapter 3 « Répéter »: one fiche per notion of the chapter
   (content.js, « Mon carnet »). The chapter introduces no function of JavaScript. */
(function (C) {
  'use strict';

  C.fiche({
    notion: 'while',
    rule: 'let i = depart;\nwhile (condition) {\n  // instructions\n  i++;\n}',
    points: [
      '`while` (« tant que ») répète son bloc **tant que la condition est vraie**. Elle est vérifiée **avant chaque tour**.',
      '`i++` ajoute 1 à `i` (c\'est `i = i + 1` en plus court) : c\'est lui qui fait changer la condition, tour après tour. Le compteur se déclare avec `let` avant la boucle.',
      'Chaque `console.log` écrit une ligne : une boucle qui affiche à chaque tour écrit une ligne par tour.',
      'Si la condition est fausse dès le départ, la boucle ne fait **aucun tour** : ce n\'est pas une erreur.'
    ],
    example: 'let stock = 50;\nlet jour = 0;\nwhile (stock >= 15) {\n  stock = stock - 15;\n  jour++;\n  console.log(`Jour ${jour} : il reste ${stock} brochures`);\n}\nconsole.log("Fini");',
    traps: [
      'Rien dans le bloc ne fait changer la condition (le `i++` oublié) : c\'est une **boucle infinie**, le jeu la coupe avec « Le programme a dépassé 60000 étapes ». Demande-toi ce qui, dans le bloc, rapproche la condition du « non ».',
      '`i + 1;` calcule une valeur sans la ranger nulle part : `i` ne change pas. Écris `i++;` ou `i = i + 1;`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'for',
    rule: 'for (depart; condition; pas) {\n  // instructions\n}\n\nfor (let i = 1; i <= n; i++) {\n  // n tours : i vaut 1, 2, …, n\n}',
    points: [
      'Trois parties séparées par des `;` : le **départ** (une seule fois, avant le premier tour), la **condition** (avant chaque tour), le **pas** (à la fin de chaque tour).',
      'C\'est un `while` rangé sur une ligne : avec `for`, impossible d\'oublier le pas.',
      '`let i = 1; i <= n` et `let i = 0; i < n` font tous les deux **n tours** ; seules les valeurs de `i` changent.',
      'Le compteur déclaré par `let` dans les parenthèses **n\'existe que dans la boucle** : après l\'accolade fermante, `i` n\'existe plus.'
    ],
    example: 'for (let i = 1; i <= 3; i++) {\n  console.log(`Tour ${i}`);\n}\nlet tours = 0;\nfor (let i = 0; i < 4; i++) {\n  tours++;\n}\nconsole.log(tours);',
    traps: [
      'Le tour de trop ou de moins : `let i = 1; i < n` fait **un tour de moins**, `let i = 0; i <= n` **un tour de trop**. Vérifie dans ta tête avec n = 1 (un seul tour ?) et n = 0 (aucun tour ?).',
      'Lire `i` après la boucle : « i is not defined ». Pour garder une valeur, range-la dans une variable déclarée **avant** la boucle.',
      'Le pas d\'un `for` s\'exécute déjà à la fin de chaque tour : n\'ajoute pas un `i++` dans les accolades, `i` avancerait de 2.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'pas',
    rule: 'for (let i = debut; i <= fin; i += pas) {  // up\n  // instructions\n}\n\nfor (let i = debut; i >= fin; i -= pas) {  // down\n  // instructions\n}',
    points: [
      '`i--` retire 1, `i += 2` c\'est `i = i + 2`, `i -= 5` c\'est `i = i - 5`.',
      '**La condition suit le sens du pas** : une boucle qui monte continue tant que `i <= fin`, une boucle qui descend tant que `i >= fin`.',
      'Avec un pas de 2 ou plus, `i` peut **sauter par-dessus** la borne : de 1 à 10 de 2 en 2, il vaut 1, 3, 5, 7, 9, puis 11.'
    ],
    example: 'for (let i = 5; i >= 1; i--) {\n  console.log(i);\n}\nconsole.log("Partez !");\nfor (let i = 0; i <= 20; i += 5) {\n  console.log(i);\n}',
    traps: [
      'Une condition dans le mauvais sens : `for (let i = 10; i <= 1; i--)` ne fait aucun tour, car 10 <= 1 est faux dès le départ. Pour descendre, c\'est `i >= 1`.',
      'Jamais `i !== 10` comme condition : avec un pas de 2 depuis 1, `i` ne vaut jamais 10 et la boucle ne s\'arrête plus. Écris `i <= 10`.',
      'Quand la borne tombe pile, elle compte : de 0 à 20 de 5 en 5, `i <= 20` passe par 20, `i < 20` non.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'accumuler',
    rule: 'let somme = 0;            // BEFORE: declare, once\nfor (let i = 1; i <= n; i++) {\n  somme += valeur;        // INSIDE: add, at every turn\n}\nconsole.log(somme);       // AFTER: print, once',
    points: [
      'Trois places, trois moments : **déclarer** avant la boucle, **ajouter** dedans, **afficher** après.',
      '`somme += i` c\'est `somme = somme + i`. Pour un produit, `p *= i`, et le produit part de **1**.',
      'Sur un texte, `+=` colle un morceau au bout : `ligne += "*";`. Le texte se déclare **vide**, `let ligne = "";`.',
      'Pour écrire plusieurs valeurs sur une seule ligne : `ligne += i + " ";` dans la boucle, puis un seul `console.log(ligne);` après.'
    ],
    example: 'let total = 0;\nfor (let j = 1; j <= 4; j++) {\n  total += j * 10 + 5;\n}\nconsole.log(`Visiteurs en 4 jours : ${total}`);\nlet ligne = "";\nfor (let i = 1; i <= 5; i++) {\n  ligne += i + " ";\n}\nconsole.log(ligne);',
    traps: [
      '`let somme = 0;` **entre les accolades** de la boucle : la somme repart de 0 à chaque tour, et n\'existe plus après la boucle (« somme is not defined »). Une variable qui accumule se déclare **avant** la boucle.',
      '`somme = 0;` remis dans la boucle efface ce qui a été accumulé : il ne reste que le dernier ajout.',
      'Le `console.log` dans la boucle affiche chaque somme provisoire : le total s\'affiche **après** l\'accolade fermante.',
      'Un produit qui part de 0 reste à 0 : écris `let p = 1;`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'compter',
    rule: 'let nb = 0;               // before: nothing counted\nfor (let i = 1; i <= n; i++) {\n  if (condition) {\n    nb++;                 // only when it is true\n  }\n}\nconsole.log(nb);          // after: the final count',
    points: [
      'Compter, c\'est accumuler en ajoutant toujours 1, mais **seulement quand la condition est vraie**.',
      'Le compteur part de 0 : s\'il n\'y a rien à compter, il reste à 0, et c\'est la bonne réponse.',
      'Compter (`nb++`) n\'est pas additionner (`somme += v`) : le compteur dit **combien de fois**, pas combien en tout.'
    ],
    example: 'let nb = 0;\nfor (let h = 1; h <= 11; h++) {\n  const v = h * (12 - h);\n  if (v >= 30) {\n    nb++;\n  }\n}\nconsole.log(`${nb} heures à 30 visiteurs ou plus`);',
    traps: [
      '`nb++` écrit hors du `if` compte **tous** les tours : il va dans les accolades du `if`.',
      'Pas de `else` qui remet `nb` à 0, et pas de `console.log` dans la boucle : le compte s\'affiche une fois, après.',
      '« Au moins 10 » compte 10 : c\'est `>= 10`, pas `> 10`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'extremum',
    rule: 'let max;\nfor (let h = 1; h <= n; h++) {\n  const v = valeur;\n  if (h === 1 || v > max) {\n    max = v;\n  }\n}\nconsole.log(max);',
    points: [
      '`max` garde la plus grande valeur vue **jusqu\'ici** : à chaque tour, une valeur plus grande prend sa place.',
      '`let max;` se déclare **avant** la boucle, sans valeur (elle vaut `undefined`), pour exister encore après elle.',
      'Au **premier tour**, il n\'y a rien à battre : la première valeur devient le maximum (`h === 1 ||`).',
      'Pour le **minimum**, c\'est pareil avec `<`. Pour savoir **où** est le maximum, range aussi le moment dans le même `if` : `heure = h;`, avec `heure` déclarée avant la boucle.'
    ],
    example: 'let max;\nlet heure;\nfor (let h = 1; h <= 10; h++) {\n  const v = h * (11 - h);\n  if (h === 1 || v > max) {\n    max = v;\n    heure = h;\n  }\n}\nconsole.log(`${max} visiteurs à ${heure} h`);',
    traps: [
      '`let max = 0;` avant la boucle : si toutes les valeurs sont négatives, aucune ne bat 0, et le programme affiche 0, qui n\'est même pas dans la suite. Même piège pour un minimum qui part de 0 quand tout est positif. Pars de la première valeur.',
      'En cas d\'égalité, le signe décide : `>` garde **la première**, `>=` garde **la dernière**. Lis bien la consigne.',
      '`const max` est refusé dès que la valeur change (« Assignment to constant variable ») : un maximum se déclare avec `let`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'reste',
    rule: 'if (i % 2 === 0)     // i is even\nif (i % 2 !== 0)     // i is odd\nif (i % 3 === 0)     // i is a multiple of 3\n\ncontinue;            // go to the next turn\nbreak;               // leave the loop',
    points: [
      '`%` donne le **reste** de la division : `17 % 5` vaut 2. Un reste de 0 veut dire « multiple ».',
      '`continue` saute la fin du tour et passe **au tour suivant**.',
      '`break` **quitte la boucle** tout de suite : le programme reprend après l\'accolade fermante.',
      'Ce qui est écrit après un `continue` ou un `break`, dans le même tour, ne s\'exécute pas : l\'ordre des lignes compte.'
    ],
    example: 'for (let i = 1; i <= 10; i++) {\n  if (i % 2 === 0) {\n    continue;\n  }\n  if (i > 7) {\n    break;\n  }\n  console.log(i);\n}',
    traps: [
      '« Impair » se teste avec `% 2 !== 0`, pas avec `% 2 === 1` : pour un nombre négatif, le reste est négatif (`-5 % 2` vaut -1).',
      '`%` n\'est pas `/` : `i / 3 === 0` n\'est vrai que pour 0. Un multiple de 3, c\'est `i % 3 === 0`.',
      '`continue` n\'arrête pas la boucle et ne la fait pas repartir du premier tour : il passe au tour suivant. C\'est `break` qui arrête.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'chercher',
    rule: 'let trouve = false;          // before: nothing found\nfor (let i = 1; i <= n; i++) {\n  if (condition) {\n    trouve = true;\n    break;                   // no need to look further\n  }\n}\nif (trouve) {                // after: conclude\n  console.log("oui");\n} else {\n  console.log("non");\n}',
    points: [
      'On ne peut répondre « non » **qu\'après avoir tout regardé**. D\'où un **drapeau** : `false` (faux) au départ, `true` (vrai) dès qu\'on trouve.',
      '`if (trouve)` veut dire « si `trouve` est vrai ».',
      'Pour garder **ce qu\'on a trouvé**, range-le dans une variable déclarée avant la boucle, juste avant le `break` : `premier = i;`. Le compteur `i` du `for` n\'existe plus après la boucle.'
    ],
    example: 'let trouve = false;\nlet racine = 0;\nfor (let i = 1; i <= 10; i++) {\n  if (i * i === 49) {\n    trouve = true;\n    racine = i;\n    break;\n  }\n}\nif (trouve) {\n  console.log(`oui, ${racine} au carré`);\n} else {\n  console.log("non");\n}',
    traps: [
      'Un `else` **dans** la boucle qui remet `trouve` à `false`, ou qui affiche « non » à chaque tour : la conclusion « non » s\'écrit **après** la boucle.',
      'Oublier le cas « rien trouvé » : sans le `else` après la boucle, le programme ne dit rien quand il n\'y a rien.',
      'Afficher `i` après la boucle : « i is not defined ». Garde le nombre trouvé dans une variable déclarée avant.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'imbriquees',
    rule: 'for (let i = 1; i <= lignes; i++) {        // one line\n  let ligne = "";\n  for (let j = 1; j <= colonnes; j++) {    // its columns\n    ligne += "*";\n  }\n  console.log(ligne);                      // the line is done\n}',
    points: [
      'Pour **chaque tour** de la boucle extérieure, la boucle intérieure fait **tous ses tours** : 3 lignes de 5 colonnes, c\'est 3 × 5 = 15 tours.',
      'Chaque boucle a **son propre compteur** (`i`, `j`), et `let j = 1` repart de 1 à chaque ligne.',
      'Une ligne se construit dans un texte déclaré au début de la boucle extérieure (`let ligne = "";`), et s\'affiche **entre** les deux accolades fermantes.',
      'La boucle intérieure peut dépendre de la ligne en cours : avec `j <= i`, la ligne `i` a `i` tours, c\'est un triangle.'
    ],
    example: 'for (let i = 1; i <= 4; i++) {\n  let ligne = "";\n  for (let j = 1; j <= i; j++) {\n    ligne += j;\n  }\n  console.log(ligne);\n}',
    traps: [
      'Réutiliser `i` dans la boucle intérieure : les deux boucles se marchent dessus. Prends un autre compteur, `j`.',
      '`let ligne = "";` déclaré avant la première boucle : les lignes s\'ajoutent les unes aux autres. Et le `console.log` dans la boucle intérieure afficherait une ligne par étoile.',
      'Les tours se **multiplient**, ils ne s\'additionnent pas : 3 lignes de 5 colonnes, c\'est 15 tours intérieurs, pas 8.'
    ],
    fns: []
  });
})(window.JPPContent);
