/* JavaScript pas à pas — the notebook, chapter 6 « Les fonctions »: one fiche per notion of the chapter and
   the methods and functions it introduces (content.js, « Mon carnet »). */
(function (C) {
  'use strict';

  C.fiche({
    notion: 'fnjs',
    rule: 'texte.length            // une propriété : sans parenthèses\ntexte.toUpperCase()     // une méthode : avec parenthèses\nconst morceaux = texte.split(";");\nconst n = Number("12");',
    points: [
      'Un texte a des **méthodes** : on écrit le texte (ou sa variable), un point, le nom de la méthode et ses parenthèses. Elle **renvoie** une valeur, qu\'on affiche ou qu\'on range.',
      '`length` est une **propriété**, sans parenthèses ; `toUpperCase()`, `toLowerCase()`, `includes(…)`, `slice(…)`, `split(…)`, `trim()` sont des méthodes, avec parenthèses.',
      'Une méthode ne change pas le texte : `nom.toUpperCase();` seul ne sert à rien, range ou affiche ce qu\'elle renvoie.',
      '`texte[0]` est la première lettre ; `texte[0].toUpperCase() + texte.slice(1)` met une majuscule au début.',
      '`Number("12")` transforme un texte en nombre, `String(5)` un nombre en texte.'
    ],
    example: 'const nom = "trilobite";\nconsole.log(nom.length);\nconsole.log(nom.toUpperCase());\nconsole.log(nom.includes("lob"));\nconsole.log(nom[0].toUpperCase() + nom.slice(1));\nconst notes = "12;8;15".split(";");\nconsole.log(Number(notes[0]) + Number(notes[1]));\nconsole.log(" Léa  ".trim() + " !");',
    traps: [
      '`nom.length()` arrête le programme (« nom.length is not a function ») : `length` s\'écrit sans parenthèses.',
      'Les morceaux de `split` sont des **textes** : `"12" + "8"` donne `"128"`. Convertis-les avec `Number` avant de calculer.',
      '`includes` distingue majuscules et minuscules : `"Trilobite".includes("tri")` est faux.',
      '`Number("douze")` donne `NaN` : un texte qui n\'est pas un nombre ne se convertit pas.'
    ],
    fns: ['toUpperCase', 'toLowerCase', 'includes', 'slice', 'split', 'trim', 'Number', 'String']
  });

  C.fiche({
    notion: 'fonction',
    rule: 'function nom(parametre1, parametre2) {\n  // ce que fait la fonction\n}\n\nnom(valeur1, valeur2);  // l\'appel',
    points: [
      'Le mot `function`, le nom, les **paramètres** entre parenthèses, puis le corps entre accolades.',
      'Écrire la fonction **ne l\'exécute pas** : elle attend d\'être **appelée**, par son nom, avec des valeurs entre parenthèses.',
      'À l\'appel, les valeurs vont dans les paramètres **dans l\'ordre** : la première valeur dans le premier paramètre.',
      'Tu l\'appelles autant de fois que tu veux, avec d\'autres valeurs à chaque fois, même dans un `for…of`.'
    ],
    example: 'function carte(nom, salle) {\n  console.log(nom + " — salle " + salle);\n}\n\ncarte("Trilobite", "R3");\ncarte("Dodo", "R1");',
    traps: [
      'Une fonction écrite mais jamais appelée n\'affiche rien : ajoute l\'appel, `carte("Dodo", "R1");`.',
      'Une valeur oubliée n\'arrête pas le programme : le paramètre vaut `undefined`, et un calcul avec lui donne `NaN`. Donne **autant de valeurs que de paramètres**.',
      'Inutile d\'écrire `let nom = "Dodo";` au-dessus de la fonction : le paramètre reçoit sa valeur au moment de l\'appel.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'return',
    rule: 'function nom(parametre) {\n  return valeur;\n}\n\nconst resultat = nom(valeur);',
    points: [
      '`return` **renvoie** une valeur au programme et **arrête** la fonction tout de suite.',
      'L\'appel est **remplacé par la valeur renvoyée** : tu peux l\'afficher, la ranger, l\'additionner, la comparer dans un `if`.',
      'La règle : la fonction **calcule et renvoie**, c\'est le programme qui **affiche**.',
      'Une fonction sans `return` renvoie `undefined`.'
    ],
    example: 'function ttc(ht) {\n  return ht * 1.2;\n}\nconst total = ttc(10) + ttc(5);\nconsole.log(total);\nif (ttc(50) > 50) {\n  console.log("Plus de 50 € TTC");\n}',
    traps: [
      'Une fonction qui fait `console.log` au lieu de `return` affiche, mais **ne renvoie rien** : son appel vaut `undefined`, et `ttc(10) + ttc(5)` donne `NaN`. Mets `return` dans la fonction, et `console.log` dans le programme.',
      '`console.log(f(3))` sur une fonction sans `return` affiche ce qu\'elle affiche, puis `undefined`.',
      '`return` n\'affiche rien : un appel seul sur sa ligne, `ttc(10);`, perd la valeur. Affiche-la ou range-la. Les lignes écrites après un `return` ne sont jamais lues.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'portee',
    rule: 'const taux = 1.2;          // la fonction le voit\nfunction ttc(ht) {\n  const prix = ht * taux;  // n\'existe que dans la fonction\n  return prix;\n}\nfunction ajouter(t, x) {\n  t.push(x);               // change le tableau de l\'appelant\n}',
    points: [
      'Une fonction **voit** les variables déclarées en dehors d\'elle, dans le programme.',
      'Une variable déclarée avec `let` ou `const` **dans** la fonction n\'existe que pendant l\'appel : ce qui doit sortir sort par `return`.',
      'Un nombre ou un texte passé en paramètre est **copié** : le changer dans la fonction ne change rien dehors.',
      'Un **tableau** ou un objet n\'est **pas copié** : la fonction et le programme désignent le même tableau, et ce qu\'elle y pousse, le programme le voit.'
    ],
    example: 'function ttc(ht) {\n  return ht * taux;\n}\nfunction ajouter(t, nom) {\n  t.push(nom);\n}\nconsole.log(ttc(10));\nconst salles = ["R1"];\najouter(salles, "R2");\nconsole.log(salles);',
    vars: { taux: 1.2 },
    traps: [
      'Un compteur ou un total déclaré **hors** de la fonction est partagé par tous les appels et ne repart pas de zéro : déclare-le **dans** la fonction.',
      'Un `let` dans la fonction crée une autre boîte, même si le programme a une variable du même nom ; un paramètre aussi cache la variable du programme qui porte son nom.',
      'Une fonction qui écrit dans le tableau reçu (`t[i] = …`, `t.push(…)`) change celui du programme. Pour le laisser intact, construis un nouveau tableau et renvoie-le.'
    ],
    fns: ['push']
  });

  C.fiche({
    notion: 'fleche',
    rule: 'const double = (x) => x * 2;\nconst admises = notes.filter((n) => n >= 10);\nconst bonifiees = notes.map((n) => n + 1);',
    points: [
      'Une **fonction fléchée** : les paramètres, `=>`, puis la valeur renvoyée. `(x) => x * 2` fait comme `function (x) { return x * 2; }`.',
      'Avec des **accolades**, c\'est un corps ordinaire : il faut écrire `return`.',
      '`t.map(f)` renvoie un **nouveau tableau**, chaque case passée dans f ; `t.filter(f)` renvoie les cases pour lesquelles f renvoie `true`.',
      'Le tableau de départ ne change pas : **range** le résultat. On peut enchaîner : `t.filter(…).map(…)`.'
    ],
    example: 'const notes = [12, 8, 15];\nconst double = (x) => x * 2;\nconsole.log(double(4));\nconsole.log(notes.map((n) => n + 1));\nconsole.log(notes.filter((n) => n >= 10));\nconsole.log(notes.filter((n) => n >= 10).length + " admise(s)");',
    traps: [
      '`(x) => { x * 2; }` renvoie `undefined` : avec des accolades, il faut `return x * 2;`.',
      '`notes.map((n) => n + 1);` seul ne change pas `notes` : le nouveau tableau est perdu. Écris `const bonifiees = notes.map(…);`.',
      'Dans `filter`, la fonction renvoie une **condition** (`n >= 10`) qui garde ou écarte la case, jamais une nouvelle valeur : pour transformer les cases, c\'est `map`.'
    ],
    fns: ['map', 'filter']
  });

  C.fn({ name: 'toUpperCase', notion: 'fnjs', sig: 'texte.toUpperCase()', does: 'Renvoie le texte en majuscules, lettres accentuées comprises.', example: 'console.log("lion".toUpperCase());\nconsole.log("Léa".toUpperCase());', note: 'Le texte de départ ne change pas : range ou affiche ce qui est renvoyé.' });
  C.fn({ name: 'toLowerCase', notion: 'fnjs', sig: 'texte.toLowerCase()', does: 'Renvoie le texte en minuscules.', example: 'console.log("DODO".toLowerCase());\nconsole.log("Ours".toLowerCase() === "ours");', note: 'Utile pour comparer sans tenir compte des majuscules : on met les deux côtés en minuscules.' });
  C.fn({ name: 'slice', notion: 'fnjs', sig: 'texte.slice(debut, fin)', does: 'Renvoie le morceau du texte de la case `debut` à la case `fin`, **non comprise**. Sans `fin`, jusqu\'au bout.', example: 'const nom = "Trilobite";\nconsole.log(nom.slice(0, 4));\nconsole.log(nom.slice(4));\nconsole.log(nom[0] + nom.slice(1).toLowerCase());', note: 'Elle marche aussi sur un tableau : `t.slice(1, 3)` renvoie un nouveau tableau des cases 1 et 2.' });
  C.fn({ name: 'split', notion: 'fnjs', sig: 'texte.split(separateur)', does: 'Découpe le texte à chaque séparateur et renvoie le **tableau** des morceaux.', example: 'const notes = "12;8;15".split(";");\nconsole.log(notes);\nconsole.log(notes.length + " notes, la deuxième : " + notes[1]);', note: 'Les morceaux sont des textes : convertis-les avec `Number` avant de calculer. C\'est l\'inverse de `join`.' });
  C.fn({ name: 'trim', notion: 'fnjs', sig: 'texte.trim()', does: 'Renvoie le texte sans les espaces du début et de la fin ; ceux du milieu restent.', example: 'const saisie = "  Ours brun ";\nconsole.log("[" + saisie.trim() + "]");\nconsole.log(saisie.trim().length);', note: 'Pratique pour nettoyer ce qu\'un utilisateur a tapé avant de le comparer.' });
  C.fn({ name: 'Number', notion: 'fnjs', sig: 'Number(valeur)', does: 'Transforme une valeur en nombre : `Number("12")` vaut 12. Les espaces autour sont ignorés.', example: 'console.log(Number("12") + 1);\nconsole.log("12" + 1);\nconsole.log(Number("douze"));', note: 'Un texte qui n\'est pas un nombre donne `NaN` (« pas un nombre »).' });
  C.fn({ name: 'String', notion: 'fnjs', sig: 'String(valeur)', does: 'Transforme une valeur en texte : `String(5)` vaut `"5"`.', example: 'console.log(String(5) + 5);\nconsole.log(String(2026).length);', note: 'Avec un texte, `+` colle : `String(5) + 5` donne « 55 ».' });
  C.fn({ name: 'map', notion: 'fleche', sig: 'tableau.map((case) => nouvelleValeur)', does: 'Renvoie un **nouveau tableau** de même longueur : chaque case passée dans la fonction.', example: 'const notes = [12, 8, 15];\nconsole.log(notes.map((n) => n + 1));\nconsole.log(notes.map((n) => n >= 10));\nconsole.log(notes);', note: 'Le tableau de départ ne change pas : range le résultat, `const bonifiees = notes.map(…);`.' });
  C.fn({ name: 'filter', notion: 'fleche', sig: 'tableau.filter((case) => condition)', does: 'Renvoie un **nouveau tableau** avec seulement les cases pour lesquelles la fonction renvoie `true`.', example: 'const notes = [12, 8, 15, 10];\nconst admises = notes.filter((n) => n >= 10);\nconsole.log(admises);\nconsole.log(admises.length);', note: 'Rien ne convient ? Il renvoie un tableau vide, `[]`, de longueur 0.' });
})(window.JPPContent);
