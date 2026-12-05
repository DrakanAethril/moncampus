/* JavaScript pas à pas — the notebook, chapter 7 « Révision »: the method to cut a big program into steps,
   mixing an array of objects, a function, a loop and conditions (content.js, « Mon carnet »). */
(function (C) {
  'use strict';

  C.fiche({
    notion: 'revision',
    rule: '// 1. lire les données : classe[0].notes[0]\nfunction calcul(donnees) {\n  // 2. le calcul pour UN élément\n  return resultat;\n}\nlet total = 0;  // 3. déclarer avant la boucle\nfor (const element of liste) {\n  if (condition) {\n    // 4. décider, compter, afficher\n  }\n}',
    points: [
      '**Lis les données** : `classe` est un tableau d\'élèves, et dans la boucle `e.notes` est le tableau des notes d\'**un** élève.',
      '**Écris la fonction** du calcul pour un seul élève et essaie-la sur un seul : `console.log(moyenne(classe[0].notes));`.',
      '**Ajoute la boucle**, et déclare **avant** elle les variables qui accumulent sur toute la classe : un total, un meilleur, un compteur.',
      '**Exécute après chaque étape** et pense aux cas cachés : un seul élève, aucune note, deux ex æquo, une moyenne pile sur une borne.',
      'Calcule avec des nombres, n\'arrondis qu\'à l\'affichage : `m.toFixed(1)` renvoie un texte.'
    ],
    example: 'function moyenne(notes) {\n  let somme = 0;\n  for (const n of notes) {\n    somme = somme + n;\n  }\n  return somme / notes.length;\n}\nconsole.log("Ont la moyenne :");\nfor (const e of classe) {\n  const m = moyenne(e.notes);\n  if (m >= 10) {\n    console.log(`${e.prenom} : ${m.toFixed(1)}`);\n  }\n}',
    vars: {
      classe: [
        { prenom: 'Léa', notes: [15, 16, 12], absences: 0 },
        { prenom: 'Tom', notes: [8, 11, 9], absences: 4 },
        { prenom: 'Inès', notes: [17, 18, 15], absences: 1 },
        { prenom: 'Hugo', notes: [10, 13, 11], absences: 6 }
      ]
    },
    traps: [
      '`classe.notes` vaut `undefined` : `classe` est le tableau des élèves. Les notes se lisent sur un élève, `e.notes` dans la boucle.',
      'Ce qui se calcule pour **toute la classe** (total, compteur) se déclare **avant** la boucle ; ce qui se calcule pour **un** élève (sa meilleure note) repart **dans** la boucle. Un `let` déclaré dans la boucle n\'existe plus après elle.',
      'Un élève sans note donne `0 / 0`, c\'est-à-dire `NaN` : teste `e.notes.length === 0` avant de calculer.',
      'Pour des mentions, teste les bornes **de la plus haute à la plus basse** (`>= 16`, puis `>= 14`…) : commencer par `>= 10` donne « Passable » à tout le monde.'
    ],
    fns: ['toFixed', 'push', 'join']
  });
})(window.JPPContent);
