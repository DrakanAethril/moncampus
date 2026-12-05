/* JavaScript pas à pas — chapter 1, « Afficher et calculer »: console.log, let and const, calculations,
   assembling text. No reminder yet (they start at level 6) and no « Suivre » table: the programs have no
   loop to follow. */
(function (C) {
  'use strict';

  C.level({
    id: 'N01', chapter: 1, num: 1, title: 'Afficher du texte', summary: 'console.log("…") · une ligne par appel', notions: ['log'],
    lessons: {
      log: {
        title: 'Un programme qui parle : console.log',
        html: `<p>Un programme JavaScript est une suite d'<b>instructions</b>, exécutées l'une après l'autre, de haut en bas. La première à connaître affiche du texte :</p>
<div class="rule"><span class="fn">console.log</span>("Bonjour !");</div>
<p><code>console.log(…)</code> affiche ce qu'on met entre ses parenthèses. Un texte s'écrit <b>entre guillemets</b>. L'instruction se termine par un <b>point-virgule</b> <code>;</code>.</p>
<p>JavaScript est sensible aux <b>majuscules</b> : <code>Console.log</code> ou <code>console.Log</code> ne marchent pas.</p>`,
        example: 'console.log("Bonjour !");\nconsole.log("Je découvre JavaScript.");',
        tryit: 'Exécute, puis change le texte du premier console.log. Enlève un guillemet et lis l\'erreur.'
      },
      lignes: {
        title: 'Une ligne par console.log',
        html: `<p>Chaque <code>console.log</code> écrit <b>une ligne</b> : deux appels, deux lignes.</p>
<div class="rule"><span class="fn">console.log</span>("Mammifères");<br><span class="fn">console.log</span>("Oiseaux");</div>
<p>Dans un texte entre guillemets, <code>\\n</code> fait aussi passer à la ligne : <code>console.log("Mammifères\\nOiseaux");</code> affiche les deux mêmes lignes.</p>
<p>Le jeu compare ce que ton programme affiche <b>ligne par ligne</b> avec ce qui est attendu.</p>`,
        example: 'console.log("Mammifères");\nconsole.log("Oiseaux");\nconsole.log("Reptiles\\nPoissons");',
        tryit: 'Combien de lignes s\'affichent ? Et si tu écris les quatre groupes dans un seul console.log ?'
      }
    },
    steps: {
      predire: { before: 'log', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: 'console.log("Bon");\nconsole.log("jour");', options: ['Bon\njour', 'Bonjour', 'Bon jour', 'console.log Bon jour'], hints: ['Chaque console.log écrit sa propre ligne.'] },
      comprendre: {},
      completer: { before: 'lignes', kind: 'complete', fixed: true, ask: 'Affiche le message « Bienvenue au muséum ! ».', template: '[[]]("Bienvenue au muséum !")[[]]', fill: ['console.log', ';'], words: ['console.log', ';', 'echo', 'print'], ref: 'console.log("Bienvenue au muséum !");', hints: ['Il manque ce qui affiche, et ce qui termine une instruction.', 'console.log("…");'] },
      reparer: { kind: 'repair', fixed: true, ask: 'Ce programme doit afficher « Salle des fossiles », puis « Entrée libre ». JavaScript refuse de l\'exécuter : répare-le.', starter: 'console.log("Salle des fossiles");\nconsole.log("Entrée libre";', ref: 'console.log("Salle des fossiles");\nconsole.log("Entrée libre");', hints: ['Lis le message : « missing ) after argument list », il manque une parenthèse fermante.', 'console.log("…");'] },
      ecrire1: { kind: 'write', fixed: true, ask: 'Affiche « JavaScript pas à pas ».', ref: 'console.log("JavaScript pas à pas");', hints: ['Une seule instruction : console.log, le texte entre guillemets, le point-virgule.', 'console.log("…");'] },
      ecrire2: { kind: 'write', fixed: true, ask: 'Affiche « Ouvert » sur une ligne, puis « de 9 h à 18 h » sur la suivante.', ref: 'console.log("Ouvert");\nconsole.log("de 9 h à 18 h");', hints: ['Deux console.log, un par ligne.', 'console.log("Ouvert");\nconsole.log("…");'] },
      ecrire3: { kind: 'write', fixed: true, ask: 'Affiche les trois salles du muséum, une par ligne : « Fossiles », « Oiseaux », « Minéraux ».', ref: 'console.log("Fossiles");\nconsole.log("Oiseaux");\nconsole.log("Minéraux");', hints: ['Trois console.log, chacun avec son texte.', 'console.log("Fossiles");\nconsole.log("…");\nconsole.log("…");'] }
    }
  });

  C.level({
    id: 'N02', chapter: 1, num: 2, title: 'Les variables', summary: 'let · const · changer · réutiliser', notions: ['variables'],
    lessons: {
      variable: {
        title: 'Ranger une valeur dans une variable',
        html: `<p>Une <b>variable</b> est une boîte qui porte un nom et contient une valeur. On la <b>déclare</b> une fois, avec <code>let</code> :</p>
<div class="rule"><span class="kw">let</span> prenom = "Léa";<br><span class="kw">let</span> age = 17;<br><span class="fn">console.log</span>(prenom);</div>
<p><code>=</code> veut dire « range la valeur de droite dans la boîte de gauche ». Un texte s'écrit entre guillemets, un nombre tel quel. Pour afficher la valeur, on écrit le nom de la variable, <b>sans guillemets</b>.</p>
<p>Ensuite, la variable peut changer, <b>sans</b> <code>let</code> : <code>age = 18;</code> remplace l'ancienne valeur. Une valeur qui ne doit jamais changer se déclare avec <code>const</code> : <code>const TVA = 1.2;</code>.</p>
<p><code>console.log</code> affiche plusieurs choses séparées par des <b>virgules</b>, avec une espace entre elles : <code>console.log(prenom, age);</code> affiche « Léa 17 ».</p>`,
        example: 'let prenom = "Léa";\nlet age = 17;\nconsole.log(prenom);\nage = 18;\nconsole.log(prenom, age);',
        tryit: 'Ouvre « Pas à pas » pour voir la boîte age changer. Écris ensuite const devant age et lis l\'erreur.'
      },
      preparees: {
        title: 'Les lignes grises',
        html: `<p>Dans les exercices, le jeu <b>prépare des variables</b> pour toi. Elles sont écrites en gris au-dessus de ton programme : c'est la situation de départ, déjà déclarée. Ne les déclare pas une deuxième fois.</p>
<p>Quand tu cliques sur « Vérifier », le jeu essaie ton programme avec <b>d'autres valeurs</b> dans ces lignes grises (les « cas cachés »). Un programme qui écrit <code>console.log("Léa");</code> au lieu de <code>console.log(prenom);</code> marche une fois, puis se trompe dès que le prénom change.</p>`,
        example: 'console.log("Bonjour", prenom);',
        vars: { prenom: 'Léa' },
        tryit: 'Le prénom vient de la ligne grise. Écris let prenom = "Tom"; sur une ligne au-dessus et lis l\'erreur.'
      }
    },
    steps: {
      predire: { before: 'variable', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: 'let stock = 5;\nstock = 8;\nconsole.log(stock);', options: ['8', '5', '58', '13'], hints: ['La deuxième ligne remplace la valeur de la boîte : que contient-elle au moment du console.log ?'] },
      comprendre: {},
      completer: { before: 'preparees', kind: 'complete', ask: 'Affiche « Bonjour », puis le prénom préparé, sur la même ligne.', template: '[[]]("Bonjour", [[]]);', fill: ['console.log', 'prenom'], words: ['console.log', 'prenom', '"prenom"', 'let', ';'], ref: 'console.log("Bonjour", prenom);', vars: { prenom: 'Léa' }, hidden: [{ vars: { prenom: 'Tom' } }, { vars: { prenom: 'Zoé' } }], hints: ['Le premier trou affiche, le second est la variable préparée, sans guillemets.', 'console.log("Bonjour", …);'] },
      reparer: { kind: 'repair', ask: 'Ce programme doit afficher la salle préparée. JavaScript s\'arrête sur une erreur : répare-le.', starter: 'console.log(Salle);', ref: 'console.log(salle);', vars: { salle: 'R3' }, hidden: [{ vars: { salle: 'R12' } }, { vars: { salle: 'Galerie' } }], traps: ['console.log("R3");'], hints: ['Lis l\'explication de l\'erreur : JavaScript ne connaît pas « Salle ». Compare avec la ligne grise.', 'Une majuscule compte : salle et Salle sont deux noms différents.'] },
      ecrire1: { kind: 'write', ask: 'Affiche l\'année préparée, puis la salle sur la ligne suivante.', ref: 'console.log(annee);\nconsole.log(salle);', vars: { annee: 1912, salle: 'R3' }, hidden: [{ vars: { annee: 2004, salle: 'R1' } }, { vars: { annee: 1958, salle: 'Réserve' } }], traps: ['console.log(1912);\nconsole.log("R3");'], hints: ['Deux variables à afficher, une par ligne.', 'console.log(annee);\nconsole.log(…);'] },
      ecrire2: { kind: 'write', ask: 'Déclare une variable total qui reçoit la valeur de prix, puis affiche total.', ref: 'let total = prix;\nconsole.log(total);', vars: { prix: 12 }, hidden: [{ vars: { prix: 7 } }, { vars: { prix: 30 } }], must: [{ re: /\b(let|const)\s+total\b/, text: 'La consigne demande de déclarer une variable <code>total</code> : <code>let total = …;</code>' }], hints: ['Une ligne pour déclarer et ranger, une ligne pour afficher.', 'let total = …;\nconsole.log(total);'] },
      ecrire3: { kind: 'write', ask: 'Range prenom dans une nouvelle variable auteur. Change ensuite prenom en « Anonyme ». Affiche enfin auteur : que reste-t-il dans la boîte ?', ref: 'let auteur = prenom;\nprenom = "Anonyme";\nconsole.log(auteur);', vars: { prenom: 'Léa' }, hidden: [{ vars: { prenom: 'Tom' } }, { vars: { prenom: 'Inès' } }], must: [{ re: /\bprenom\s*=\s*["'`]Anonyme/, text: 'La consigne demande de changer <code>prenom</code> en « Anonyme » avant d\'afficher <code>auteur</code>.' }], hints: ['Trois lignes, dans l\'ordre de la consigne. Ouvre « Pas à pas » pour voir les deux boîtes.', 'let auteur = prenom;\nprenom = "…";\nconsole.log(…);'] }
    }
  });

  C.mastery({
    id: 'M01', chapter: 1, title: 'console.log et variables', covers: ['N01', 'N02'], draw: 3,
    pool: [
      { ask: 'Affiche le nom du spécimen préparé.', ref: 'console.log(nom);', vars: { nom: 'Trilobite' }, hidden: [{ vars: { nom: 'Ammonite' } }, { vars: { nom: 'Loup gris' } }], hints: ['Une seule instruction.', 'console.log(…);'] },
      { ask: 'Affiche « Salle : », puis la salle préparée, sur la même ligne.', ref: 'console.log("Salle :", salle);', vars: { salle: 'R2' }, hidden: [{ vars: { salle: 'R5' } }, { vars: { salle: 'Réserve' } }], hints: ['console.log peut afficher deux choses séparées par une virgule.', 'console.log("Salle :", …);'] },
      { ask: 'Affiche le prénom, puis l\'âge sur la ligne suivante.', ref: 'console.log(prenom);\nconsole.log(age);', vars: { prenom: 'Léa', age: 17 }, hidden: [{ vars: { prenom: 'Tom', age: 19 } }, { vars: { prenom: 'Zoé', age: 16 } }], hints: ['Deux console.log.', 'console.log(prenom);\nconsole.log(…);'] },
      { ask: 'Range ville dans une nouvelle variable depart, puis affiche depart deux fois, une par ligne.', ref: 'let depart = ville;\nconsole.log(depart);\nconsole.log(depart);', vars: { ville: 'Limoges' }, hidden: [{ vars: { ville: 'Brive' } }, { vars: { ville: 'Tulle' } }], must: [{ re: /\b(let|const)\s+depart\b/, text: 'La consigne demande une variable <code>depart</code>.' }], hints: ['Déclare d\'abord, affiche ensuite.', 'let depart = ville;\nconsole.log(depart);\n…'] },
      { ask: 'Change la valeur de etat en « fermé », puis affiche salle et etat sur deux lignes.', ref: 'etat = "fermé";\nconsole.log(salle);\nconsole.log(etat);', vars: { salle: 'R4', etat: 'ouvert' }, hidden: [{ vars: { salle: 'R1', etat: 'ouvert' } }, { vars: { salle: 'Hall', etat: 'travaux' } }], hints: ['etat est déjà déclarée dans les lignes grises : pas de let.', 'etat = "fermé";\nconsole.log(salle);\nconsole.log(etat);'] },
      { ask: 'Affiche l\'inventaire, puis le nom, puis l\'année, une valeur par ligne.', ref: 'console.log(inventaire);\nconsole.log(nom);\nconsole.log(annee);', vars: { inventaire: 'MHN-0142', nom: 'Trilobite', annee: 1911 }, hidden: [{ vars: { inventaire: 'MHN-0007', nom: 'Ammonite', annee: 1950 } }, { vars: { inventaire: 'MHN-1200', nom: 'Grand pingouin', annee: 1844 } }], hints: ['Trois valeurs, trois console.log.', 'console.log(inventaire);\n…'] },
      { ask: 'Échange les valeurs de a et b en passant par une troisième variable c, puis affiche a et b sur deux lignes.', ref: 'let c = a;\na = b;\nb = c;\nconsole.log(a);\nconsole.log(b);', vars: { a: 'Oiseaux', b: 'Reptiles' }, hidden: [{ vars: { a: 'R1', b: 'R2' } }, { vars: { a: 'jour', b: 'nuit' } }], hints: ['Si tu écris a = b; tout de suite, l\'ancienne valeur de a est perdue : garde-la d\'abord dans c.', 'let c = a;\na = b;\nb = c;'] },
      { ask: 'Affiche « Bienvenue », le prénom préparé, puis « ! », sur une seule ligne.', ref: 'console.log("Bienvenue", prenom, "!");', vars: { prenom: 'Léa' }, hidden: [{ vars: { prenom: 'Tom' } }, { vars: { prenom: 'Inès' } }], hints: ['Trois choses dans un seul console.log, séparées par des virgules.', 'console.log("Bienvenue", …, "!");'] },
      { ask: 'La variable note vaut une première note. Range-la dans une nouvelle variable ancienne, remplace note par 20, puis affiche ancienne puis note, une par ligne.', ref: 'let ancienne = note;\nnote = 20;\nconsole.log(ancienne);\nconsole.log(note);', vars: { note: 12 }, hidden: [{ vars: { note: 8 } }, { vars: { note: 15 } }], hints: ['Garde l\'ancienne valeur avant de la remplacer.', 'let ancienne = note;\nnote = 20;\n…'] }
    ]
  });

  C.level({
    id: 'N03', chapter: 1, num: 3, title: 'Calculer', summary: '+ - * / % · priorités · Math.floor · toFixed', notions: ['calculs'],
    lessons: {
      operateurs: {
        title: 'Les calculs',
        html: `<p>JavaScript calcule avec <code>+</code>, <code>-</code>, <code>*</code> (multiplier) et <code>/</code> (diviser). Comme en mathématiques, <b>la multiplication et la division passent avant</b> l'addition et la soustraction ; les parenthèses passent avant tout :</p>
<div class="rule"><span class="fn">console.log</span>(2 + 3 * 4);    <span class="c">// 14</span><br><span class="fn">console.log</span>((2 + 3) * 4);  <span class="c">// 20</span></div>
<p>Un calcul peut utiliser des variables, et son résultat peut être rangé : <code>let total = prix * quantite;</code></p>
<p>Ce qui suit <code>//</code> est un <b>commentaire</b> : JavaScript l'ignore.</p>`,
        example: 'let prix = 8;\nlet quantite = 3;\nlet total = prix * quantite;\nconsole.log(total);',
        tryit: 'Ajoute 2 euros de frais : let total = prix * quantite + 2;'
      },
      division: {
        title: 'Diviser, garder le reste, arrondir',
        html: `<p><code>/</code> donne le résultat exact, avec ses décimales : <code>7 / 2</code> vaut <code>3.5</code> (un point, pas une virgule).</p>
<ul><li><code>Math.floor(7 / 2)</code> garde la <b>partie entière</b> : 3.</li><li><code>7 % 2</code> donne le <b>reste</b> de la division : 1. C'est le « modulo ».</li><li><code>Math.round(2.6)</code> <b>arrondit</b> à l'entier le plus proche : 3.</li><li><code>(2.456).toFixed(2)</code> écrit le nombre avec <b>exactement 2 décimales</b> : « 2.46 ». C'est la façon d'afficher un prix.</li></ul>
<div class="rule"><span class="kw">let</span> minutes = 135;<br><span class="fn">console.log</span>(Math.floor(minutes / 60));  <span class="c">// 2 heures</span><br><span class="fn">console.log</span>(minutes % 60);              <span class="c">// et 15 minutes</span></div>
<p>Les nombres à virgule sont rangés en binaire, comme dans tous les langages : <code>0.1 + 0.2</code> affiche <code>0.30000000000000004</code>. Pour un prix, <code>toFixed(2)</code> remet les choses d'aplomb.</p>`,
        example: 'let minutes = 135;\nconsole.log(Math.floor(minutes / 60));\nconsole.log(minutes % 60);\nconsole.log(0.1 + 0.2);\nconsole.log((0.1 + 0.2).toFixed(2));',
        tryit: 'Essaie avec 59 minutes, puis avec 60.'
      }
    },
    steps: {
      predire: { before: 'operateurs', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: 'console.log(2 + 3 * 4);', options: ['20', '14', '24', '9'], hints: ['La multiplication passe avant l\'addition.'] },
      comprendre: {},
      completer: { kind: 'complete', ask: 'Affiche le prix total de quantite billets à prix euros chacun.', template: 'console.log([[]] [[]] [[]]);', fill: ['quantite', '*', 'prix'], words: ['quantite', 'prix', '*', '+', '/', 'x'], ref: 'console.log(quantite * prix);', vars: { quantite: 3, prix: 8 }, hidden: [{ vars: { quantite: 1, prix: 12 } }, { vars: { quantite: 5, prix: 6.5 } }], hints: ['Le prix total, c\'est le nombre de billets multiplié par le prix d\'un billet. Multiplier s\'écrit *.', 'console.log(quantite * …);'] },
      reparer: { kind: 'repair', ask: 'Ce programme doit afficher la moyenne des deux notes a et b. Avec 12 et 16, il affiche 20 au lieu de 14 : répare-le.', starter: 'console.log(a + b / 2);', ref: 'console.log((a + b) / 2);', vars: { a: 12, b: 16 }, hidden: [{ vars: { a: 9, b: 10 } }, { vars: { a: 0, b: 20 } }], hints: ['Qu\'est-ce que JavaScript calcule en premier, l\'addition ou la division ?', 'console.log((… + …) / 2);'] },
      ecrire1: { before: 'division', kind: 'write', ask: 'Affiche le nombre de semaines complètes contenues dans jours jours.', ref: 'console.log(Math.floor(jours / 7));', vars: { jours: 30 }, hidden: [{ vars: { jours: 7 }, label: 'jours = 7 (pile une semaine)' }, { vars: { jours: 6 }, label: 'jours = 6 (pas une semaine entière)' }, { vars: { jours: 100 } }], traps: ['console.log(Math.round(jours / 7));'], hints: ['Une semaine, c\'est 7 jours. Tu veux la partie entière de la division, sans décimales.', 'console.log(Math.floor(jours / …));'] },
      ecrire2: { kind: 'write', ask: 'Affiche le nombre de jours qui restent en plus des semaines complètes de jours jours.', ref: 'console.log(jours % 7);', vars: { jours: 30 }, hidden: [{ vars: { jours: 7 }, label: 'jours = 7 (aucun jour en plus)' }, { vars: { jours: 13 } }, { vars: { jours: 100 } }], hints: ['C\'est le reste de la division par 7.', 'console.log(jours % …);'] },
      ecrire3: { kind: 'write', ask: 'Affiche le prix TTC avec exactement 2 décimales : le prix hors taxe ht augmenté de 20 %.', ref: 'console.log((ht * 1.2).toFixed(2));', vars: { ht: 10 }, hidden: [{ vars: { ht: 12.5 } }, { vars: { ht: 9.99 }, label: 'ht = 9.99 (un résultat à arrondir)' }], hints: ['Augmenter de 20 %, c\'est multiplier par 1.2. Puis toFixed(2) sur le résultat, entre parenthèses.', 'console.log((ht * 1.2).toFixed(…));'] }
    }
  });

  C.level({
    id: 'N04', chapter: 1, num: 4, title: 'Assembler un texte', summary: '"…" + valeur · `…${valeur}…` · "2" + 3', notions: ['concat'],
    lessons: {
      plus: {
        title: 'Le + colle les textes',
        html: `<p>Entre deux textes, <code>+</code> <b>colle</b> : il assemble des textes et des valeurs en un seul texte.</p>
<div class="rule"><span class="fn">console.log</span>("Bonjour " + prenom + " !");</div>
<p>Pense aux espaces : ils font partie des textes entre guillemets. <code>"Bonjour" + prenom</code> colle tout : « BonjourLéa ».</p>
<p>Attention : dès qu'il y a un texte, <code>+</code> colle au lieu d'additionner. <code>"2" + 3</code> donne <code>"23"</code>, et <code>"Total : " + 5 + 7</code> donne « Total : 57 » : JavaScript lit de gauche à droite. Un calcul au milieu d'un texte se met <b>entre parenthèses</b> : <code>"Total : " + (5 + 7)</code>.</p>`,
        example: 'let prenom = "Léa";\nlet age = 17;\nconsole.log(prenom + " a " + age + " ans.");\nconsole.log("Total : " + 5 + 7);\nconsole.log("Total : " + (5 + 7));',
        tryit: 'Enlève les espaces dans " a " et regarde le résultat.'
      },
      gabarits: {
        title: 'Les gabarits `…${…}…`',
        html: `<p>Un texte écrit entre <b>accents graves</b> <code>\`…\`</code> (Alt Gr + 7) est un <b>gabarit</b> : tout ce qui est écrit dans <code>\${…}</code> est calculé, puis mis à sa place dans le texte.</p>
<div class="rule"><span class="fn">console.log</span>(\`Bonjour \${prenom}, tu as \${age} ans.\`);</div>
<p>On peut y mettre un calcul : <code>\`Total : \${a + b} €\`</code> affiche la somme, sans piège de collage.</p>
<p>Entre guillemets ordinaires, <code>\${prenom}</code> reste du texte : il n'est pas remplacé.</p>`,
        example: 'let prenom = "Léa";\nlet age = 17;\nconsole.log(`Bonjour ${prenom}, tu as ${age} ans.`);\nconsole.log(`Dans 3 ans : ${age + 3} ans.`);\nconsole.log("Bonjour ${prenom}");',
        tryit: 'Quelle ligne affiche la valeur, laquelle affiche ${prenom} tel quel ?'
      }
    },
    steps: {
      predire: { before: 'plus', kind: 'choose', ask: 'Sans l\'exécuter : qu\'affiche ce programme ?', code: 'let n = "3";\nconsole.log(n + 2);', options: ['32', '5', 'n2', '3 2'], hints: ['Regarde bien la première ligne : n contient un texte, entre guillemets.'] },
      comprendre: {},
      completer: { kind: 'complete', ask: 'Affiche « Bonjour Léa ! » avec le prénom préparé.', template: 'console.log("Bonjour " [[]] prenom [[]] " !");', fill: ['+', '+'], words: ['+', '.', '&', '*'], ref: 'console.log("Bonjour " + prenom + " !");', vars: { prenom: 'Léa' }, hidden: [{ vars: { prenom: 'Tom' } }, { vars: { prenom: 'Inès' } }], hints: ['Il faut coller trois morceaux : quel signe assemble du texte ?', 'console.log("Bonjour " + prenom + …);'] },
      reparer: { before: 'gabarits', kind: 'repair', ask: 'Ce programme doit afficher le total des deux achats a et b, sous la forme « Total : 12 € ». Avec 5 et 7, il affiche « Total : 57 € » : répare-le.', starter: 'console.log("Total : " + a + b + " €");', ref: 'console.log("Total : " + (a + b) + " €");', vars: { a: 5, b: 7 }, hidden: [{ vars: { a: 10, b: 0 } }, { vars: { a: 2.5, b: 4 } }], traps: ['console.log("Total : 12 €");'], hints: ['Après un texte, + colle : il faut faire le calcul avant de le coller.', 'Des parenthèses autour de a + b, ou un gabarit : `Total : ${a + b} €`.'] },
      ecrire1: { kind: 'write', ask: 'Affiche « Léa a 17 ans. » avec le prénom et l\'âge préparés.', ref: 'console.log(prenom + " a " + age + " ans.");', vars: { prenom: 'Léa', age: 17 }, hidden: [{ vars: { prenom: 'Tom', age: 19 } }, { vars: { prenom: 'Zoé', age: 16 } }], traps: ['console.log("Léa a " + age + " ans.");'], hints: ['Quatre morceaux : le prénom, « a », l\'âge, « ans. ». Attention aux espaces. Un gabarit marche aussi.', 'console.log(`${prenom} a ${…} ans.`);'] },
      ecrire2: { kind: 'write', ask: 'Affiche le spécimen sous la forme « Trilobite (salle R3) ».', ref: 'console.log(`${nom} (salle ${salle})`);', vars: { nom: 'Trilobite', salle: 'R3' }, hidden: [{ vars: { nom: 'Ammonite', salle: 'R1' } }, { vars: { nom: 'Loup gris', salle: 'R4' } }], hints: ['Le nom, puis « (salle », la salle, et la parenthèse fermante.', 'console.log(`${nom} (salle ${…})`);'] },
      ecrire3: { kind: 'write', ask: 'Affiche « 3 billets : 24 € », où 3 est quantite et 24 le prix total (quantite fois prix).', ref: 'console.log(`${quantite} billets : ${quantite * prix} €`);', vars: { quantite: 3, prix: 8 }, hidden: [{ vars: { quantite: 1, prix: 12 } }, { vars: { quantite: 4, prix: 5 } }], hints: ['Le calcul peut se faire dans une variable d\'abord : let total = quantite * prix;', 'let total = quantite * prix;\nconsole.log(`${quantite} billets : ${total} €`);'] }
    }
  });

  C.mastery({
    id: 'M02', chapter: 1, title: 'calculer et assembler', covers: ['N03', 'N04'], draw: 3,
    pool: [
      { ask: 'Affiche la somme de a et b.', ref: 'console.log(a + b);', vars: { a: 12, b: 30 }, hidden: [{ vars: { a: 0, b: 7 } }, { vars: { a: -3, b: 3 } }], hints: ['Additionner s\'écrit +.', 'console.log(a + …);'] },
      { ask: 'Affiche le périmètre d\'un rectangle de longueur l et de largeur w : deux fois la somme des deux.', ref: 'console.log(2 * (l + w));', vars: { l: 5, w: 3 }, hidden: [{ vars: { l: 10, w: 1 } }, { vars: { l: 4, w: 4 } }], hints: ['Attention aux priorités : la somme d\'abord, entre parenthèses.', 'console.log(2 * (… + …));'] },
      { ask: 'Affiche « Bonjour Léa » (avec le prénom préparé), en un seul texte collé avec +.', ref: 'console.log("Bonjour " + prenom);', vars: { prenom: 'Léa' }, hidden: [{ vars: { prenom: 'Tom' } }, { vars: { prenom: 'Inès' } }], hints: ['Le texte, une espace, puis la variable, collés par +.', 'console.log("Bonjour " + …);'] },
      { ask: 'Affiche le nombre d\'heures complètes dans minutes minutes.', ref: 'console.log(Math.floor(minutes / 60));', vars: { minutes: 135 }, hidden: [{ vars: { minutes: 60 } }, { vars: { minutes: 59 } }], hints: ['Une heure, c\'est 60 minutes : la partie entière de la division.', 'console.log(Math.floor(minutes / …));'] },
      { ask: 'Affiche une durée de minutes minutes sous la forme « 2 h 15 ».', ref: 'console.log(`${Math.floor(minutes / 60)} h ${minutes % 60}`);', vars: { minutes: 135 }, hidden: [{ vars: { minutes: 60 } }, { vars: { minutes: 7 } }], hints: ['Les heures avec Math.floor, les minutes restantes avec %.', 'console.log(`${Math.floor(minutes / 60)} h ${…}`);'] },
      { ask: 'Affiche la moyenne de a, b et c avec exactement une décimale.', ref: 'console.log(((a + b + c) / 3).toFixed(1));', vars: { a: 12, b: 15, c: 10 }, hidden: [{ vars: { a: 10, b: 10, c: 11 } }, { vars: { a: 20, b: 0, c: 9 } }], hints: ['La somme entre parenthèses, divisée par 3, puis toFixed(1) sur le tout.', 'console.log(((… + … + …) / 3).toFixed(1));'] },
      { ask: 'Affiche « Trilobite : 1911 » avec le nom et l\'année préparés.', ref: 'console.log(nom + " : " + annee);', vars: { nom: 'Trilobite', annee: 1911 }, hidden: [{ vars: { nom: 'Ammonite', annee: 1950 } }, { vars: { nom: 'Loup gris', annee: 2004 } }], hints: ['Le nom, « : », l\'année.', 'console.log(`${nom} : ${…}`);'] },
      { ask: 'Affiche l\'âge du spécimen en actuelle s\'il est entré au muséum en entree, sous la forme « 113 ans ».', ref: 'console.log(`${actuelle - entree} ans`);', vars: { actuelle: 2026, entree: 1913 }, hidden: [{ vars: { actuelle: 2026, entree: 2025 } }, { vars: { actuelle: 2030, entree: 1950 } }], hints: ['Une soustraction, puis le texte « ans ». Attention : après un texte, + colle.', 'console.log(`${actuelle - entree} ans`);'] },
      { ask: 'Affiche le prix réduit avec exactement 2 décimales : prix moins 10 %.', ref: 'console.log((prix * 0.9).toFixed(2));', vars: { prix: 20 }, hidden: [{ vars: { prix: 9.99 } }, { vars: { prix: 3 } }], hints: ['Enlever 10 %, c\'est multiplier par 0.9.', 'console.log((prix * 0.9).toFixed(…));'] }
    ]
  });
})(window.JPPContent);
