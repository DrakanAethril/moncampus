/* JavaScript pas à pas — the notebook, chapter 2 « Décider »: one fiche per notion of the chapter
   (content.js, « Mon carnet »). The chapter's chips are all operators and keywords (switch is a statement,
   not a function), so it has no entry of « Fonctions et méthodes ». */
(function (C) {
  'use strict';

  C.fiche({
    notion: 'comparer',
    rule: 'a === b    // égal à (trois =)\na !== b    // différent de\na < b      // strictement plus petit\na > b      // strictement plus grand\na <= b     // plus petit ou égal\na >= b     // plus grand ou égal',
    points: [
      'Une comparaison pose une question : la réponse est **vrai** (`true`) ou **faux** (`false`), et `console.log` l\'affiche telle quelle.',
      '`>` **exclut** la valeur, `>=` l\'**accepte** : avec `note = 10`, `note > 10` est faux, `note >= 10` est vrai.',
      'Les textes se comparent lettre par lettre : majuscules et accents comptent, `"r3" === "R3"` est faux.',
      'Un nombre n\'est jamais identique à un texte : `17 === "17"` est faux.'
    ],
    example: 'let note = 10;\nconsole.log(note > 10);\nconsole.log(note >= 10);\nconsole.log("r3" === "R3");',
    traps: [
      'Un seul `=` **range** au lieu de comparer : `console.log(salle = "R3")` affiche « R3 » et change `salle`. Pour comparer : `===`.',
      'Le `=` s\'écrit toujours en dernier : `<=` et `>=`, jamais `=<`.',
      '`==` et `!=`, à deux signes, convertissent avant de comparer : le jeu les signale. Écris `===` et `!==`.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'if',
    rule: 'if (condition) {\n  // exécuté seulement si la condition est vraie\n}',
    points: [
      'La condition s\'écrit **entre parenthèses**, le bloc **entre accolades** : il ne s\'exécute que si la condition est vraie.',
      'Si elle est fausse, JavaScript saute le bloc et continue après l\'accolade fermante : un `if` faux n\'arrête pas le programme.',
      'Ce sont les accolades, pas le décalage de 2 espaces, qui disent où le bloc s\'arrête.',
      'Pour changer une valeur « seulement dans un cas », déclare-la avant le `if` avec `let` : le bloc la modifie.'
    ],
    example: 'let note = 17;\nlet badge = "aucun";\nif (note >= 16) {\n  badge = "or";\n}\nconsole.log(`Badge : ${badge}`);',
    traps: [
      'Pas de point-virgule après `if (…)` : `if (note >= 16);` termine le `if` tout de suite, et le bloc qui suit s\'exécute toujours.',
      'La ligne placée après `}` n\'est pas un « sinon » : elle s\'exécute dans tous les cas. Pour le cas contraire, il faut un `else`.',
      'Sans accolades, un `if` ne commande que la ligne qui le suit, même si la suivante est décalée.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'else',
    rule: 'if (condition) {\n  // si la condition est vraie\n} else {\n  // sinon\n}',
    points: [
      '`else` (« sinon ») donne un bloc pour le cas où la condition est fausse.',
      'Avec `if … else`, **exactement un** des deux blocs s\'exécute : jamais les deux, jamais aucun.',
      'Le `else` reçoit le **contraire** de la condition : le contraire de `>=` est `<`, celui de `>` est `<=`, celui de `===` est `!==`.'
    ],
    example: 'let note = 9;\nif (note >= 10) {\n  console.log("Admis");\n} else {\n  console.log("Refusé");\n}',
    traps: [
      '`else` n\'a **jamais** de condition : `else (note < 10)` est une erreur. Il prend tout ce que le `if` n\'a pas pris.',
      'Deux `if` à la place d\'un `if … else` laissent des trous : avec `if (note > 10)` puis `if (note < 10)`, la note 10 n\'affiche rien.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'elseif',
    rule: 'if (condition1) {\n  // cas 1\n} else if (condition2) {\n  // cas 2\n} else {\n  // tous les autres cas\n}',
    points: [
      'JavaScript teste les conditions **de haut en bas**, exécute le bloc de la **première vraie**, puis saute tout le reste.',
      'Range les cas **du plus exigeant au moins exigeant** : `>= 10000` avant `>= 1000`.',
      'Le `else` final, sans condition, prend tout ce qui reste. Sans lui, il peut arriver qu\'aucun bloc ne s\'exécute.',
      'Pour ranger une valeur selon le cas, déclare la variable **avant** : `let tarif;`, puis `tarif = …;` dans chaque bloc.'
    ],
    example: 'let valeur = 50000;\nif (valeur >= 10000) {\n  console.log("Trésor");\n} else if (valeur >= 1000) {\n  console.log("Précieux");\n} else {\n  console.log("Courant");\n}',
    traps: [
      'À l\'envers, un cas devient inatteignable : si `valeur >= 1000` est testé d\'abord, « Trésor » ne s\'affiche jamais.',
      'Des `if` séparés ne sont pas des `else if` : chacun est testé pour lui-même et plusieurs blocs peuvent s\'exécuter ; un `else` final n\'appartient alors qu\'au dernier `if`.',
      'Un `let tarif = 5;` écrit **dans** un bloc crée une variable qui n\'existe que dans ce bloc : après l\'accolade, « tarif is not defined ».'
    ],
    fns: []
  });

  C.fiche({
    notion: 'bornes',
    rule: 'age >= 18    // « au moins 18 », « à partir de 18 » : 18 dedans\nage > 18     // « plus de 18 », « au-delà de 18 » : 18 dehors\nnote < 10    // « moins de 10 », « sous 10 » : 10 dehors\nnote <= 10   // « jusqu\'à 10 », « 10 compris » : 10 dedans',
    points: [
      'Avant d\'écrire une condition, demande-toi : **la borne est-elle dedans ou dehors ?**',
      'Écris la **vraie borne** de l\'énoncé : une note peut valoir 9.5, donc « au moins 10 » s\'écrit `>= 10`, pas `> 9`.',
      'Pour vérifier, essaie **chaque borne et la valeur juste à côté** (9.5 et 10, 11.5 et 12…), pas une valeur au milieu.',
      'Dans une suite d\'`else if` bien rangée, la borne du haut est déjà réglée par le cas d\'avant : pas besoin de la répéter.'
    ],
    example: 'let age = 12;\nif (age <= 12) {\n  console.log("Tarif enfant");\n} else {\n  console.log("Plein tarif");\n}',
    traps: [
      '« Jusqu\'à 12 » **inclut** 12 : c\'est `<= 12`, pas `< 12`.',
      'Remplacer `<= 12` par `< 13` marche avec des âges entiers, mais se trompe dès qu\'une valeur a des décimales, comme 12.5.',
      'Un programme qui marche avec une valeur ne marche pas forcément avec toutes : les cas cachés du jeu visent justement les bornes.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'etou',
    rule: 'if (condition1 && condition2) {\n  // les deux sont vraies\n}\nif (condition1 || condition2) {\n  // au moins une est vraie\n}',
    points: [
      '`&&` (« et ») : vrai seulement si **les deux** conditions sont vraies. C\'est un intervalle : `note >= 10 && note < 12`.',
      '`||` (« ou ») : vrai si **au moins une** est vraie, ou les deux. C\'est « en dehors » : `age < 26 || age >= 65`.',
      'Chaque côté répète la variable et la comparaison : `classe === "Mammifères" || classe === "Oiseaux"`.'
    ],
    example: 'let age = 70;\nif (age < 26 || age >= 65) {\n  console.log("Gratuit");\n} else {\n  console.log("9 €");\n}',
    traps: [
      '`10 <= note < 12` ne donne pas d\'erreur, mais compare `true` ou `false` à 12 : c\'est **toujours vrai**. Écris `note >= 10 && note < 12`.',
      '« Entre 5 et 10 », c\'est `&&` : `x > 5 || x < 10` est **toujours vrai**.',
      '`classe === "Mammifères" || "Oiseaux"` ne compare rien après le `||` : un texte non vide compte comme vrai, la condition l\'est toujours.',
      'Le « et » du français trompe : « les Mammifères et les Oiseaux vont en R1 » s\'écrit avec `||`, car un spécimen n\'est jamais des deux classes à la fois.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'non',
    rule: 'if (!(condition)) {\n  // la condition est fausse\n}\nif (condition1 && (condition2 || condition3)) {\n  // des parenthèses dès qu\'on mélange && et ||\n}',
    points: [
      '`!` (« non ») retourne une condition : vrai devient faux, faux devient vrai. Devant une parenthèse, il porte sur **toute** la parenthèse.',
      '`&&` passe avant `||`, comme `*` avant `+` : `a || b && c` se lit `a || (b && c)`.',
      'Dès que tu mélanges `&&` et `||`, **mets des parenthèses**, même quand elles ne changent rien : elles disent ce que tu veux.'
    ],
    example: 'let jour = "lundi";\nlet age = 70;\nif (jour === "mercredi" && (age < 12 || age >= 65)) {\n  console.log("Gratuit");\n} else {\n  console.log("Payant");\n}',
    traps: [
      'Le contraire d\'un « et » est un « ou » : « pas (au moins 10 et moins de 3 absences) », c\'est `note < 10 || absences >= 3`.',
      '« Ni la Réserve ni l\'Atelier » s\'écrit `salle !== "Réserve" && salle !== "Atelier"` : avec `||`, ce serait toujours vrai.',
      'Sans parenthèses après le `!`, `!salle === "Réserve"` retourne `salle` seule : c\'est toujours faux. Écris `!(salle === "Réserve")`.',
      'Sans parenthèses, `jour === "mercredi" && age < 12 || age >= 65` rend les 65 ans et plus gratuits **tous les jours**.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'imbrique',
    rule: 'if (condition1) {\n  if (condition2) {\n    // condition1 et condition2 vraies\n  } else {\n    // condition1 vraie, condition2 fausse\n  }\n} else {\n  // condition1 fausse\n}',
    points: [
      'Un bloc peut contenir un autre `if` : celui de l\'intérieur n\'est testé **que si** la condition extérieure est vraie.',
      'Chaque `else` appartient au `if` dont il suit l\'accolade fermante. Décale de 2 espaces par niveau pour voir qui va avec qui.',
      'Sans `else` à l\'extérieur, deux `if` emboîtés se collent avec `&&` : `if (salle === "R1" && valeur >= 1000)`.'
    ],
    example: 'let salle = "R1";\nlet valeur = 300;\nif (salle === "R1") {\n  if (valeur >= 1000) {\n    console.log("Vitrine à clé");\n  } else {\n    console.log("Vitrine ouverte");\n  }\n}',
    traps: [
      'JavaScript teste toujours le `if` **extérieur** d\'abord, jamais l\'intérieur en premier.',
      'Un `else` se rattache au `if` dont il suit l\'accolade fermante, pas à celui que tu crois : compte les accolades.',
      'Aplatir avec `&&` quand il y a un `else` mélange deux cas : « pas en R1 » et « en R1 mais bon marché ». S\'ils doivent afficher des choses différentes, garde l\'imbrication.'
    ],
    fns: []
  });

  C.fiche({
    notion: 'identique',
    rule: 'a === b   // même valeur et même type\na !== b   // pas identiques\n\nswitch (variable) {\n  case valeur1:\n  case valeur2:\n    // pour valeur1 ou valeur2\n    break;\n  case valeur3:\n    // pour valeur3\n    break;\n  default:\n    // tous les autres cas\n}',
    points: [
      '`17` est un nombre, `"17"` un texte : les guillemets changent le **type**. `17 === "17"` est faux.',
      '`==` convertit avant de comparer (`17 == "17"` est vrai, `0 == ""` aussi) : on ne l\'écrit pas. Utilise toujours `===` et `!==`.',
      '`switch` compare une même variable à des valeurs précises, avec `===`, et exécute tout à partir du `case` qui correspond **jusqu\'au `break`**.',
      'Deux `case` l\'un sous l\'autre partagent les mêmes lignes ; `default` prend tout le reste.'
    ],
    example: 'let saisie = "17";\nconsole.log(saisie === 17);\nconsole.log(Number(saisie) === 17);\nswitch (saisie) {\n  case 17:\n    console.log("le nombre 17");\n    break;\n  case "17":\n    console.log("le texte 17");\n    break;\n  default:\n    console.log("autre chose");\n}',
    traps: [
      'Un `break` oublié : JavaScript « tombe » dans le `case` suivant et exécute aussi ses lignes.',
      '`case 6:` ne prend pas le texte `"6"` : `switch` compare avec `===`, le type compte.',
      'Sans `default`, une valeur absente de tous les `case` n\'exécute rien : une variable rangée dans le `switch` reste `undefined`.',
      '`switch` compare des valeurs exactes : pour des intervalles, comme les mentions, garde `if … else if`.'
    ],
    fns: []
  });
})(window.JPPContent);
