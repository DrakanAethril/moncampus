/* JavaScript pas à pas — chapter 8, « JavaScript dans une page »: the DOM. N51 reads and changes the page
   (querySelector, textContent, classList, createElement, appendChild), N52 reacts to the visitor (clicks and
   typing, value is a text, textContent rather than innerHTML for what the visitor typed). A program of this
   chapter runs in a page (`page`) and may be sent events (`events`, played after the program, in order): it
   is checked on the page it leaves, whitespace between tags ignored. A « Suivre » table (`cases`) runs
   without a page, on the plain logic a listener will hold. The final test closes the file. */
(function (C) {
  'use strict';

  /* Misconceptions shared by the exercises (tested on the code, after a failed check). */
  var ONE_ELEMENT = { re: /const\s+\w+\s*=\s*document\.createElement\([^)]*\);[\s\S]*\bfor\s*\(/, text: 'L’élément est créé une seule fois, avant la boucle : <code>appendChild</code> le <b>déplace</b> à chaque tour au lieu d’en ajouter un nouveau. Crée-le dans la boucle.' };
  var FIXED_COUNT = { re: /<\s*3\s*;/, text: 'La liste n’a pas toujours 3 éléments : parcours-la avec <code>for (const … of …)</code>.' };
  var INNER = { re: /\.innerHTML\s*=/, text: '<code>innerHTML</code> lit le texte comme du HTML : ce que le visiteur a tapé (<code>&lt;b&gt;</code>…) deviendrait de vraies balises. Pour afficher un texte, c’est <code>textContent</code>.' };
  var CONCAT = { re: /\+\s*\w+\.value\b(?!\s*\))|\b\w+\.value\s*\+\s*\d/, text: '<code>value</code> est toujours un texte : <code>"0" + "3"</code> colle au lieu d’additionner. Convertis d’abord avec <code>Number(champ.value)</code>.' };
  var EMPTY = { out: function (o, code) { return /isNaN/.test(code) && !/===\s*""/.test(code); }, text: '<code>Number("")</code> vaut 0, pas <code>NaN</code> : un champ vide passe le test <code>isNaN</code>. Teste aussi <code>champ.value === ""</code>.' };

  C.level({
    id: 'N51', chapter: 8, num: 51, title: 'Lire et modifier la page', summary: 'document.querySelector · textContent · classList · createElement · appendChild', notions: ['dom'],
    lessons: {
      page: {
        title: 'La page, vue par JavaScript',
        html: `<p>Jusqu'ici, ton programme affichait du texte avec <code>console.log</code>. Dans un navigateur, JavaScript sert surtout à <b>modifier la page</b> que le visiteur regarde. La page lui est donnée sous la forme d'un objet tout prêt, <code>document</code> :</p>
<div class="rule"><span class="kw">const</span> titre = document.<span class="fn">querySelector</span>("#titre");<br>titre.textContent = "Salle R2";</div>
<ul><li><code>document.querySelector("…")</code> cherche dans la page le <b>premier</b> élément qui correspond au sélecteur, comme en CSS : <code>"#titre"</code> (l'id titre), <code>".salle"</code> (la classe salle), <code>"li"</code> (une balise), <code>"#notes li"</code> (un li dans #notes).</li>
<li>S'il ne trouve rien, il renvoie <code>null</code> ; la ligne suivante s'arrête alors sur « Cannot set properties of null ». Vérifie l'orthographe du sélecteur, et le <code>#</code> ou le <code>.</code>.</li>
<li><code>textContent</code> est le texte de l'élément : on le lit, ou on le remplace. C'est <b>toujours un texte</b> : <code>"4" + 2</code> donne « 42 ».</li>
<li><code>classList.add("alerte")</code> ajoute une classe sans enlever les autres, <code>classList.remove(…)</code> en retire une. <code>el.hidden = true</code> cache l'élément, <code>false</code> le montre.</li></ul>
<p><code>document.querySelectorAll("li")</code> donne <b>tous</b> les éléments qui correspondent, à parcourir avec <code>for (const li of …)</code>.</p>
<p>Dans ce chapitre, ton programme reçoit une page (dessinée au-dessus de l'éditeur). Le jeu ne compare plus ce que tu affiches : il compare <b>la page que ton programme laisse</b> à la page attendue.</p>`,
        page: '<h1>Muséum</h1><p id="salle">Salle R1</p><p class="etat">ouverte</p>',
        example: 'const salle = document.querySelector("#salle");\nsalle.textContent = "Salle R2";\nconst etat = document.querySelector(".etat");\netat.textContent = "fermée";\netat.classList.add("alerte");',
        tryit: 'Écris "#sale" au lieu de "#salle" et exécute : querySelector ne trouve rien, il renvoie null. Lis l\'erreur.'
      },
      creer: {
        title: 'Ajouter des éléments à la page',
        html: `<p>Pour ajouter une ligne à une liste, on <b>fabrique</b> l'élément, on le remplit, puis on l'<b>accroche</b> dans la page :</p>
<div class="rule"><span class="kw">const</span> li = document.<span class="fn">createElement</span>("li");<br>li.textContent = "R1";<br>liste.<span class="fn">appendChild</span>(li);</div>
<p><code>createElement("li")</code> crée un élément <code>&lt;li&gt;</code> vide, encore hors de la page. <code>appendChild(li)</code> le place à la fin de <code>liste</code>. Un élément peut en contenir d'autres : une ligne <code>tr</code> reçoit ses cases <code>td</code>, puis la ligne va dans le tableau.</p>
<p>Avec une boucle, on fabrique un élément <b>par tour</b>. Le piège : créer le <code>li</code> une seule fois, avant la boucle. Un élément n'est qu'à un endroit à la fois : <code>appendChild</code> le <b>déplace</b> à chaque tour, et la liste n'en montre qu'un, le dernier.</p>
<p><code>liste.textContent = ""</code> vide un élément de tout ce qu'il contient.</p>`,
        page: '<h2>Salles</h2><ul id="salles"></ul>',
        example: 'const liste = document.querySelector("#salles");\nfor (const s of salles) {\n  const li = document.createElement("li");\n  li.textContent = s;\n  liste.appendChild(li);\n}',
        vars: { salles: ['R1', 'R2', 'R3'] },
        tryit: 'Déplace la ligne du createElement au-dessus du for : combien de li reste-t-il dans la page ?'
      }
    },
    steps: {
      predire: {
        before: 'page', kind: 'choose', ask: 'Sans l\'exécuter : quelle page ce programme laisse-t-il ?',
        page: '<p class="salle">R1</p><p class="salle">R2</p>',
        code: 'const p = document.querySelector(".salle");\np.textContent = "Fermée";\np.classList.add("alerte");',
        options: ['<p class="salle alerte">Fermée</p><p class="salle">R2</p>', '<p class="salle alerte">Fermée</p><p class="salle alerte">Fermée</p>', '<p class="alerte">Fermée</p><p class="salle">R2</p>', '<p class="salle alerte">R1Fermée</p><p class="salle">R2</p>'],
        hints: ['querySelector ne donne que le premier élément trouvé ; textContent remplace le texte ; classList.add ajoute une classe à celles qui sont déjà là.']
      },
      comprendre: {},
      completer: {
        before: 'creer', kind: 'complete', ask: 'Remplis la liste #salles : un li par salle de salles.',
        page: '<h2>Salles</h2><ul id="salles"></ul>',
        template: 'const liste = document.querySelector("#salles");\nfor (const s of salles) {\n  const li = document.[[]]("li");\n  li.[[]] = s;\n  liste.[[]](li);\n}',
        fill: ['createElement', 'textContent', 'appendChild'], words: ['createElement', 'querySelector', 'textContent', 'value', 'appendChild', 'push'],
        ref: 'const liste = document.querySelector("#salles");\nfor (const s of salles) {\n  const li = document.createElement("li");\n  li.textContent = s;\n  liste.appendChild(li);\n}',
        vars: { salles: ['R1', 'R3', 'R5'] },
        hidden: [{ vars: { salles: ['R2'] }, label: 'une seule salle' }, { vars: { salles: [] }, label: 'aucune salle : la liste reste vide' }, { vars: { salles: ['R4', 'R2', 'R1', 'R5'] } }],
        hints: ['On fabrique le li, on lui donne son texte, puis on l\'accroche dans la liste.', 'const li = document.createElement(…);\nli.textContent = s;\nliste.appendChild(…);']
      },
      reparer: {
        kind: 'repair', ask: 'Cette page doit montrer un li par spécimen dans la liste #specimens. Elle n\'en montre qu\'un, le dernier : répare-la.',
        page: '<h2>Spécimens</h2><ul id="specimens"></ul>',
        starter: 'const liste = document.querySelector("#specimens");\nconst li = document.createElement("li");\nfor (const nom of noms) {\n  li.textContent = nom;\n  liste.appendChild(li);\n}',
        ref: 'const liste = document.querySelector("#specimens");\nfor (const nom of noms) {\n  const li = document.createElement("li");\n  li.textContent = nom;\n  liste.appendChild(li);\n}',
        vars: { noms: ['Trilobite', 'Loup gris', 'Quartz rose'] },
        hidden: [{ vars: { noms: [] }, label: 'aucun spécimen : une liste vide' }, { vars: { noms: ['Ammonite', 'Grand pingouin'] } }, { vars: { noms: ['Ammonite'] }, label: 'un seul spécimen' }],
        traps: ['const liste = document.querySelector("#specimens");\nfor (let i = 0; i < 3; i++) {\n  const li = document.createElement("li");\n  li.textContent = noms[i];\n  liste.appendChild(li);\n}'],
        ir: [ONE_ELEMENT, FIXED_COUNT],
        hints: ['Un élément n\'est qu\'à un endroit à la fois : pour avoir trois li, il faut en fabriquer trois, un par tour.', 'for (const nom of noms) {\n  const li = document.createElement("li");\n  …\n}']
      },
      ecrire1: {
        kind: 'write', ask: 'Écris dans le titre #titre « Salle R2 », avec la salle préparée, et dans le paragraphe #nb « 3 spécimens », avec le nombre de noms de noms.',
        page: '<h1 id="titre">Salle ?</h1><p id="nb">? spécimens</p>',
        ref: 'document.querySelector("#titre").textContent = `Salle ${salle}`;\ndocument.querySelector("#nb").textContent = `${noms.length} spécimens`;',
        vars: { salle: 'R2', noms: ['Trilobite', 'Loup gris', 'Quartz rose'] },
        hidden: [{ vars: { salle: 'R5', noms: ['Ammonite'] } }, { vars: { salle: 'Réserve', noms: ['Mammouth', 'Iguane', 'Améthyste', 'Hibou', 'Ammonite'] } }],
        traps: ['document.querySelector("#titre").textContent = `Salle ${salle}`;\ndocument.querySelector("#nb").textContent = "3 spécimens";'],
        ir: [{ re: /["`]3 spécimens/, text: 'Le nombre de spécimens change d’un cas à l’autre : calcule-le avec <code>noms.length</code>.' }],
        hints: ['Deux querySelector, deux textContent ; le nombre de noms, c\'est noms.length.', 'document.querySelector("#titre").textContent = `Salle ${…}`;\ndocument.querySelector("#nb").textContent = `${…} spécimens`;']
      },
      ecrire2: {
        kind: 'write', ask: 'Remplis la liste #eleves : un li par élève, sous la forme « Léa : 14 ». Si la note est sous la moyenne (moins de 10), le li porte la classe alerte.',
        page: '<h2>Notes</h2><ul id="eleves"></ul>',
        ref: `const liste = document.querySelector("#eleves");
for (const e of eleves) {
  const li = document.createElement("li");
  li.textContent = \`\${e.nom} : \${e.note}\`;
  if (e.note < 10) {
    li.classList.add("alerte");
  }
  liste.appendChild(li);
}`,
        vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 8 }, { nom: 'Inès', note: 17 }] },
        hidden: [{ vars: { eleves: [{ nom: 'Hugo', note: 10 }, { nom: 'Nora', note: 9 }] }, label: 'Hugo a pile 10 : pas d\'alerte' }, { vars: { eleves: [] }, label: 'aucun élève' }, { vars: { eleves: [{ nom: 'Zoé', note: 3 }, { nom: 'Sami', note: 19 }, { nom: 'Jade', note: 9 }] } }],
        traps: [`const liste = document.querySelector("#eleves");
for (const e of eleves) {
  const li = document.createElement("li");
  li.textContent = \`\${e.nom} : \${e.note}\`;
  if (e.note <= 10) {
    li.classList.add("alerte");
  }
  liste.appendChild(li);
}`],
        ir: [{ re: /<=\s*10/, text: '10, c’est la moyenne : pas d’alerte. « Moins de 10 » s’écrit <code>&lt; 10</code>.' }, ONE_ELEMENT],
        hints: ['Dans la boucle : fabrique le li, donne-lui son texte, ajoute la classe si la note est sous 10, puis accroche-le.', 'const li = document.createElement("li");\nli.textContent = `${e.nom} : ${e.note}`;\nif (…) {\n  li.classList.add("alerte");\n}\nliste.appendChild(li);']
      },
      ecrire3: {
        kind: 'write', ask: 'Ajoute au tableau #collection une ligne tr par spécimen, avec deux cases td : son nom, puis sa valeur suivie de « € » (450 €). S\'il n\'y a aucun spécimen, écris plutôt « Aucun spécimen. » dans le paragraphe #message.',
        page: '<h2>Collection</h2><table id="collection"><tr><th>Nom</th><th>Valeur</th></tr></table><p id="message"></p>',
        ref: `const table = document.querySelector("#collection");
if (specimens.length === 0) {
  document.querySelector("#message").textContent = "Aucun spécimen.";
}
for (const sp of specimens) {
  const tr = document.createElement("tr");
  const nom = document.createElement("td");
  nom.textContent = sp.nom;
  const valeur = document.createElement("td");
  valeur.textContent = \`\${sp.valeur} €\`;
  tr.appendChild(nom);
  tr.appendChild(valeur);
  table.appendChild(tr);
}`,
        vars: { specimens: [{ nom: 'Trilobite', valeur: 450 }, { nom: 'Loup gris', valeur: 1200 }, { nom: 'Quartz rose', valeur: 80 }] },
        hidden: [{ vars: { specimens: [] }, label: 'aucun spécimen' }, { vars: { specimens: [{ nom: 'Ammonite', valeur: 300 }] }, label: 'un seul spécimen' }, { vars: { specimens: [{ nom: 'Mammouth', valeur: 9000 }, { nom: 'Améthyste', valeur: 60 }] } }],
        traps: [`const table = document.querySelector("#collection");
for (const sp of specimens) {
  const tr = document.createElement("tr");
  const nom = document.createElement("td");
  nom.textContent = sp.nom;
  const valeur = document.createElement("td");
  valeur.textContent = \`\${sp.valeur} €\`;
  tr.appendChild(nom);
  tr.appendChild(valeur);
  table.appendChild(tr);
}`],
        ir: [{ out: function (o) { return /<p id="message"><\/p>/.test(o) && !/<td>/.test(o); }, text: 'Une liste vide n’ajoute aucune ligne, et le message reste vide : teste d’abord <code>specimens.length === 0</code>.' }, ONE_ELEMENT],
        hints: ['Un if sur specimens.length pour le message ; puis, dans la boucle, une ligne tr qui reçoit deux td, et la ligne va dans le tableau.', 'if (specimens.length === 0) {\n  document.querySelector("#message").textContent = "Aucun spécimen.";\n}\nfor (const sp of specimens) {\n  const tr = document.createElement("tr");\n  const nom = document.createElement("td");\n  …\n  tr.appendChild(nom);\n  …\n  table.appendChild(tr);\n}']
      },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  C.mastery({
    id: 'M23', chapter: 8, title: 'La page', covers: ['N51'], draw: 3,
    pool: [
      {
        ask: 'Remplis la liste numérotée #inscrits : un li par prénom de prenoms.',
        page: '<h2>Inscrits</h2><ol id="inscrits"></ol>',
        ref: 'const liste = document.querySelector("#inscrits");\nfor (const p of prenoms) {\n  const li = document.createElement("li");\n  li.textContent = p;\n  liste.appendChild(li);\n}',
        vars: { prenoms: ['Léa', 'Tom', 'Inès'] },
        hidden: [{ vars: { prenoms: ['Zoé'] }, label: 'un seul prénom' }, { vars: { prenoms: [] }, label: 'aucun prénom' }, { vars: { prenoms: ['Hugo', 'Nora', 'Sami', 'Jade'] } }],
        traps: ['const liste = document.querySelector("#inscrits");\nfor (let i = 0; i < 3; i++) {\n  const li = document.createElement("li");\n  li.textContent = prenoms[i];\n  liste.appendChild(li);\n}'],
        ir: [ONE_ELEMENT, FIXED_COUNT],
        hints: ['Un li fabriqué, rempli et accroché à chaque tour de boucle.', 'for (const p of prenoms) {\n  const li = document.createElement("li");\n  li.textContent = …;\n  liste.appendChild(…);\n}']
      },
      {
        ask: 'Remplis la liste déroulante #salles : un élément option par salle de salles, avec la salle pour texte.',
        page: '<label for="salles">Salle</label><select id="salles"></select>',
        ref: 'const choix = document.querySelector("#salles");\nfor (const s of salles) {\n  const option = document.createElement("option");\n  option.textContent = s;\n  choix.appendChild(option);\n}',
        vars: { salles: ['R1', 'R2', 'R4'] },
        hidden: [{ vars: { salles: ['R5'] }, label: 'une seule salle' }, { vars: { salles: [] }, label: 'aucune salle' }, { vars: { salles: ['R1', 'R2', 'R3', 'R4', 'R5'] } }],
        traps: ['const choix = document.querySelector("#salles");\nfor (let i = 0; i < 3; i++) {\n  const option = document.createElement("option");\n  option.textContent = salles[i];\n  choix.appendChild(option);\n}'],
        ir: [ONE_ELEMENT, FIXED_COUNT],
        hints: ['Comme une liste : createElement("option") à chaque tour, puis appendChild dans le select.', 'for (const s of salles) {\n  const option = document.createElement("option");\n  …\n  choix.appendChild(option);\n}']
      },
      {
        ask: 'Ajoute au tableau #notes une ligne tr par élève, avec deux cases td : son nom, puis sa note suivie de « /20 » (14/20).',
        page: '<table id="notes"></table>',
        ref: 'const table = document.querySelector("#notes");\nfor (const e of eleves) {\n  const tr = document.createElement("tr");\n  const nom = document.createElement("td");\n  nom.textContent = e.nom;\n  const note = document.createElement("td");\n  note.textContent = `${e.note}/20`;\n  tr.appendChild(nom);\n  tr.appendChild(note);\n  table.appendChild(tr);\n}',
        vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 8 }, { nom: 'Inès', note: 17 }] },
        hidden: [{ vars: { eleves: [{ nom: 'Zoé', note: 20 }] }, label: 'une seule élève' }, { vars: { eleves: [] }, label: 'aucun élève' }, { vars: { eleves: [{ nom: 'Hugo', note: 11 }, { nom: 'Nora', note: 6 }] } }],
        traps: ['const table = document.querySelector("#notes");\nfor (let i = 0; i < 3; i++) {\n  const tr = document.createElement("tr");\n  const nom = document.createElement("td");\n  nom.textContent = eleves[i].nom;\n  const note = document.createElement("td");\n  note.textContent = `${eleves[i].note}/20`;\n  tr.appendChild(nom);\n  tr.appendChild(note);\n  table.appendChild(tr);\n}'],
        ir: [ONE_ELEMENT, FIXED_COUNT],
        hints: ['À chaque tour : une ligne tr, deux cases td remplies et accrochées dans la ligne, puis la ligne dans le tableau.', 'const tr = document.createElement("tr");\nconst nom = document.createElement("td");\nnom.textContent = e.nom;\n…\ntr.appendChild(nom);\n…\ntable.appendChild(tr);']
      },
      {
        ask: 'Remplis la liste #specimens : un li par spécimen, avec son nom. Si sa valeur atteint 1000 € ou plus, ajoute « (pièce rare) » après le nom : « Loup gris (pièce rare) ».',
        page: '<ul id="specimens"></ul>',
        ref: 'const liste = document.querySelector("#specimens");\nfor (const sp of specimens) {\n  const li = document.createElement("li");\n  li.textContent = sp.nom;\n  if (sp.valeur >= 1000) {\n    li.textContent = `${sp.nom} (pièce rare)`;\n  }\n  liste.appendChild(li);\n}',
        vars: { specimens: [{ nom: 'Trilobite', valeur: 450 }, { nom: 'Loup gris', valeur: 1200 }, { nom: 'Quartz rose', valeur: 80 }] },
        hidden: [{ vars: { specimens: [{ nom: 'Ammonite', valeur: 1000 }, { nom: 'Iguane', valeur: 999 }] }, label: 'une valeur pile à 1000 €' }, { vars: { specimens: [] }, label: 'aucun spécimen' }],
        traps: ['const liste = document.querySelector("#specimens");\nfor (const sp of specimens) {\n  const li = document.createElement("li");\n  li.textContent = sp.nom;\n  if (sp.valeur > 1000) {\n    li.textContent = `${sp.nom} (pièce rare)`;\n  }\n  liste.appendChild(li);\n}'],
        ir: [{ re: />\s*1000\b/, text: '« 1000 € ou plus » comprend 1000 : c’est <code>&gt;= 1000</code>.' }, ONE_ELEMENT],
        hints: ['Le texte du li est le nom, ou le nom suivi de « (pièce rare) » si la valeur est d\'au moins 1000.', 'li.textContent = sp.nom;\nif (sp.valeur >= 1000) {\n  li.textContent = `${sp.nom} (pièce rare)`;\n}']
      },
      {
        ask: 'Écris dans le titre #titre « Spécimens : 3 », avec le nombre de noms de noms, puis remplis la liste #liste : un li par nom.',
        page: '<h2 id="titre"></h2><ul id="liste"></ul>',
        ref: 'document.querySelector("#titre").textContent = `Spécimens : ${noms.length}`;\nconst liste = document.querySelector("#liste");\nfor (const n of noms) {\n  const li = document.createElement("li");\n  li.textContent = n;\n  liste.appendChild(li);\n}',
        vars: { noms: ['Trilobite', 'Loup gris', 'Quartz rose'] },
        hidden: [{ vars: { noms: [] }, label: 'aucun nom : Spécimens : 0' }, { vars: { noms: ['Ammonite', 'Mammouth', 'Iguane', 'Améthyste', 'Hibou'] } }],
        traps: ['document.querySelector("#titre").textContent = "Spécimens : 3";\nconst liste = document.querySelector("#liste");\nfor (const n of noms) {\n  const li = document.createElement("li");\n  li.textContent = n;\n  liste.appendChild(li);\n}'],
        ir: [{ re: /Spécimens\s*:\s*\d/, text: 'Le nombre de spécimens change d’un cas à l’autre : calcule-le avec <code>noms.length</code>.' }, ONE_ELEMENT],
        hints: ['noms.length donne le nombre de noms, pour le titre ; la boucle remplit la liste.', 'document.querySelector("#titre").textContent = `Spécimens : ${…}`;\nfor (const n of noms) {\n  …\n}']
      },
      {
        ask: 'Ajoute au tableau #collection une ligne par spécimen (deux cases : le nom, puis la valeur suivie de « € »), puis une dernière ligne avec « Total » et la somme des valeurs suivie de « € ».',
        page: '<table id="collection"></table>',
        ref: `const table = document.querySelector("#collection");
function ajouterLigne(gauche, droite) {
  const tr = document.createElement("tr");
  const td1 = document.createElement("td");
  td1.textContent = gauche;
  const td2 = document.createElement("td");
  td2.textContent = droite;
  tr.appendChild(td1);
  tr.appendChild(td2);
  table.appendChild(tr);
}
let total = 0;
for (const sp of specimens) {
  total += sp.valeur;
  ajouterLigne(sp.nom, \`\${sp.valeur} €\`);
}
ajouterLigne("Total", \`\${total} €\`);`,
        vars: { specimens: [{ nom: 'Trilobite', valeur: 450 }, { nom: 'Loup gris', valeur: 1200 }, { nom: 'Quartz rose', valeur: 80 }] },
        hidden: [{ vars: { specimens: [] }, label: 'aucun spécimen : total 0 €' }, { vars: { specimens: [{ nom: 'Ammonite', valeur: 300 }, { nom: 'Mammouth', valeur: 9000 }] } }],
        traps: [`const table = document.querySelector("#collection");
function ajouterLigne(gauche, droite) {
  const tr = document.createElement("tr");
  const td1 = document.createElement("td");
  td1.textContent = gauche;
  const td2 = document.createElement("td");
  td2.textContent = droite;
  tr.appendChild(td1);
  tr.appendChild(td2);
  table.appendChild(tr);
}
for (const sp of specimens) {
  ajouterLigne(sp.nom, \`\${sp.valeur} €\`);
}
ajouterLigne("Total", "1730 €");`],
        ir: [{ re: /for\s*\([^)]*\)\s*\{[^}]*let\s+total\s*=\s*0/, text: 'Le total est remis à 0 à chaque tour : prépare <code>let total = 0;</code> avant la boucle.' }, { re: /1730/, text: 'La somme change d’un cas à l’autre : additionne les valeurs dans la boucle.' }],
        hints: ['Une ligne de deux cases se fabrique deux fois de la même façon : écris une fonction qui l\'ajoute. Prépare let total = 0 avant la boucle, et la ligne « Total » après.', 'function ajouterLigne(gauche, droite) {\n  … une ligne tr, deux td, table.appendChild(tr) …\n}\nlet total = 0;\nfor (const sp of specimens) {\n  total += sp.valeur;\n  ajouterLigne(sp.nom, `${sp.valeur} €`);\n}\najouterLigne("Total", `${total} €`);']
      },
      {
        ask: 'Chaque li de la liste #notes contient une note (« 14 »). Ajoute la classe alerte à chaque li dont la note est sous 10.',
        page: '<ul id="notes"><li>14</li><li>8</li><li>17</li><li>9</li></ul>',
        ref: 'for (const li of document.querySelectorAll("#notes li")) {\n  if (Number(li.textContent) < 10) {\n    li.classList.add("alerte");\n  }\n}',
        hidden: [{ page: '<ul id="notes"><li>10</li><li>9.5</li><li>12</li></ul>', label: 'une note pile à 10, une à 9.5' }, { page: '<ul id="notes"></ul>', label: 'aucune note' }, { page: '<ul id="notes"><li>3</li><li>20</li></ul>' }],
        traps: ['for (const li of document.querySelectorAll("#notes li")) {\n  if (Number(li.textContent) <= 10) {\n    li.classList.add("alerte");\n  }\n}'],
        ir: [{ re: /<=\s*10/, text: '10, c’est la moyenne : pas d’alerte. « Sous 10 » s’écrit <code>&lt; 10</code>.' }],
        hints: ['querySelectorAll donne tous les li de la liste ; pour chacun, convertis son texte en nombre et compare-le à 10.', 'for (const li of document.querySelectorAll("#notes li")) {\n  if (Number(li.textContent) < 10) {\n    …\n  }\n}']
      },
      {
        ask: 'Remplis la liste #inscrits : un li par prénom de prenoms. Si la liste prenoms est vide, écris plutôt « Aucun inscrit. » dans le paragraphe #message.',
        page: '<h2>Inscrits</h2><ul id="inscrits"></ul><p id="message"></p>',
        ref: 'if (prenoms.length === 0) {\n  document.querySelector("#message").textContent = "Aucun inscrit.";\n}\nconst liste = document.querySelector("#inscrits");\nfor (const p of prenoms) {\n  const li = document.createElement("li");\n  li.textContent = p;\n  liste.appendChild(li);\n}',
        vars: { prenoms: ['Nora', 'Sami', 'Jade'] },
        hidden: [{ vars: { prenoms: [] }, label: 'personne d\'inscrit' }, { vars: { prenoms: ['Léa'] }, label: 'une seule inscrite' }],
        traps: ['const liste = document.querySelector("#inscrits");\nfor (const p of prenoms) {\n  const li = document.createElement("li");\n  li.textContent = p;\n  liste.appendChild(li);\n}'],
        ir: [ONE_ELEMENT],
        hints: ['Un if sur prenoms.length === 0 pour le message ; la boucle, elle, ne fait rien sur une liste vide.', 'if (prenoms.length === 0) {\n  document.querySelector("#message").textContent = "Aucun inscrit.";\n}\nfor (const p of prenoms) {\n  …\n}']
      },
      {
        ask: 'Ajoute au tableau #notes une ligne tr par élève : une case td pour le nom, une pour la note. La case de la note porte la classe bien si la note est de 12 ou plus, sinon la classe faible.',
        page: '<table id="notes"></table>',
        ref: 'const table = document.querySelector("#notes");\nfor (const e of eleves) {\n  const tr = document.createElement("tr");\n  const nom = document.createElement("td");\n  nom.textContent = e.nom;\n  const note = document.createElement("td");\n  note.textContent = e.note;\n  if (e.note >= 12) {\n    note.classList.add("bien");\n  } else {\n    note.classList.add("faible");\n  }\n  tr.appendChild(nom);\n  tr.appendChild(note);\n  table.appendChild(tr);\n}',
        vars: { eleves: [{ nom: 'Léa', note: 14 }, { nom: 'Tom', note: 8 }, { nom: 'Inès', note: 17 }] },
        hidden: [{ vars: { eleves: [{ nom: 'Hugo', note: 12 }, { nom: 'Nora', note: 11 }] }, label: 'Hugo a pile 12' }, { vars: { eleves: [] }, label: 'aucun élève' }],
        traps: ['const table = document.querySelector("#notes");\nfor (const e of eleves) {\n  const tr = document.createElement("tr");\n  const nom = document.createElement("td");\n  nom.textContent = e.nom;\n  const note = document.createElement("td");\n  note.textContent = e.note;\n  if (e.note > 12) {\n    note.classList.add("bien");\n  } else {\n    note.classList.add("faible");\n  }\n  tr.appendChild(nom);\n  tr.appendChild(note);\n  table.appendChild(tr);\n}'],
        ir: [{ re: />\s*12\b/, text: '« 12 ou plus » comprend 12 : c’est <code>&gt;= 12</code>.' }, ONE_ELEMENT],
        hints: ['À chaque tour : la ligne et ses deux cases ; un if choisit la classe de la case de la note.', 'const note = document.createElement("td");\nnote.textContent = e.note;\nif (e.note >= 12) {\n  note.classList.add("bien");\n} else {\n  note.classList.add(…);\n}']
      }
    ]
  });

  C.level({
    id: 'N52', chapter: 8, num: 52, title: 'Réagir à l\'utilisateur', summary: 'addEventListener · "click" · "input" · value · Number(…) · textContent plutôt qu\'innerHTML', notions: ['evenements'],
    lessons: {
      ecouter: {
        title: 'Réagir à un clic',
        html: `<p>Une page vivante réagit à ce que fait le visiteur. On demande à un élément d'<b>écouter</b> un événement, et on lui donne la fonction à exécuter quand il arrive :</p>
<div class="rule">bouton.<span class="fn">addEventListener</span>("click", () =&gt; {<br>  total++;<br>  affichage.textContent = total;<br>});</div>
<p>La fonction n'est <b>pas</b> exécutée tout de suite : ton programme se termine, puis elle s'exécute <b>à chaque clic</b>, une fois par clic. <code>"click"</code> est le nom de l'événement ; pour un champ de saisie, ce sera <code>"input"</code>.</p>
<p>Une variable déclarée <b>hors</b> de la fonction, comme <code>let total = 0;</code>, garde sa valeur d'un clic à l'autre. Déclarée dans la fonction, elle repartirait de zéro à chaque clic.</p>
<p>Dans les exercices, c'est le jeu qui joue le visiteur : <b>après</b> ton programme, il envoie les événements écrits sous la page (trois clics, une saisie…), puis il regarde la page. Les cas cachés envoient d'autres événements.</p>`,
        page: '<p>Visiteurs : <span id="total">0</span></p><button id="ajouter">+1</button>',
        events: [{ type: 'click', target: '#ajouter' }, { type: 'click', target: '#ajouter' }, { type: 'click', target: '#ajouter' }],
        example: 'let total = 0;\nconst bouton = document.querySelector("#ajouter");\nbouton.addEventListener("click", () => {\n  total++;\n  document.querySelector("#total").textContent = total;\n});',
        tryit: 'Le jeu clique trois fois. Déplace let total = 0; dans la fonction : que devient le compteur ?'
      },
      saisie: {
        title: 'Lire ce que le visiteur tape',
        html: `<p><code>champ.value</code> est ce qui est écrit dans un champ <code>&lt;input&gt;</code>. L'événement <code>"input"</code> arrive à chaque modification du champ. Deux règles :</p>
<ul><li><code>value</code> est <b>toujours un texte</b>, même quand le visiteur tape 3. <code>champ.value + 2</code> donne « 32 » : convertis d'abord avec <code>Number(champ.value)</code>. <code>Number("abc")</code> vaut <code>NaN</code>, que l'on teste avec <code>isNaN(n)</code> ; attention, <code>Number("")</code> vaut 0 : un champ vide se teste à part, <code>champ.value === ""</code>.</li>
<li>Pour afficher ce que le visiteur a tapé, utilise <b><code>textContent</code></b>, jamais <code>innerHTML</code>. <code>innerHTML</code> lit le texte comme du HTML : si quelqu'un tape <code>&lt;b&gt;Zoé&lt;/b&gt;</code>, ou pire une balise qui lance un script, elle devient une <b>vraie balise</b> de la page (une faille XSS). <code>textContent</code> montre le texte tel qu'il a été tapé, chevrons compris.</li></ul>
<div class="rule"><span class="kw">const</span> n = <span class="fn">Number</span>(champ.value);<br><span class="kw">if</span> (champ.value === "" || <span class="fn">isNaN</span>(n)) { … } <span class="c">// not a number</span><br>salut.textContent = \`Bonjour \${champ.value}\`;  <span class="c">// never innerHTML</span></div>`,
        page: '<input id="qte"><p id="prix"></p>',
        events: [{ type: 'input', target: '#qte', value: '3' }],
        example: 'const champ = document.querySelector("#qte");\nchamp.addEventListener("input", () => {\n  const qte = Number(champ.value);\n  const prix = document.querySelector("#prix");\n  if (champ.value === "" || isNaN(qte)) {\n    prix.textContent = "Nombre invalide";\n  } else {\n    prix.textContent = `${qte * 8} €`;\n  }\n});',
        tryit: 'Écris champ.value + 2 à la place de qte * 8 : le visiteur tape 3, et la page affiche « 32 € ».'
      }
    },
    steps: {
      predire: {
        before: 'ecouter', kind: 'choose', ask: 'Le visiteur clique trois fois sur le bouton. Sans l\'exécuter : quelle page reste-t-il ?',
        page: '<p id="total">0</p><button id="plus">+2</button>',
        events: [{ type: 'click', target: '#plus' }, { type: 'click', target: '#plus' }, { type: 'click', target: '#plus' }],
        code: 'let n = 0;\nconst bouton = document.querySelector("#plus");\nbouton.addEventListener("click", () => {\n  n = n + 2;\n  document.querySelector("#total").textContent = n;\n});',
        options: ['<p id="total">6</p><button id="plus">+2</button>', '<p id="total">2</p><button id="plus">+2</button>', '<p id="total">0</p><button id="plus">+2</button>', '<p id="total">222</p><button id="plus">+2</button>'],
        hints: ['La fonction s\'exécute une fois par clic, et n, déclarée hors de la fonction, garde sa valeur d\'un clic à l\'autre.']
      },
      suivre: {
        before: 'saisie', kind: 'cases', ask: 'Pour chaque texte tapé dans le champ (la variable saisie), qu\'affiche ce programme ?',
        code: 'const n = Number(saisie);\nif (saisie === "" || isNaN(n)) {\n  console.log("Nombre invalide");\n} else {\n  console.log(`${n * 8} €`);\n}',
        var: 'saisie', values: ['3', 'abc', '', '2.5'],
        hints: ['Number convertit le texte : Number("abc") vaut NaN, et le texte vide est arrêté par le premier test (Number("") vaudrait 0).']
      },
      comprendre: {},
      completer: {
        kind: 'complete', ask: 'À chaque clic sur le bouton #ajouter, ajoute 1 au compteur et affiche-le dans #total.',
        page: '<p>Total : <span id="total">0</span></p><button id="ajouter">Ajouter</button>',
        events: [{ type: 'click', target: '#ajouter' }, { type: 'click', target: '#ajouter' }],
        template: 'let n = 0;\nconst bouton = document.querySelector("#ajouter");\nbouton.[[]]([[]], () => {\n  n++;\n  document.querySelector("#total").[[]] = n;\n});',
        fill: ['addEventListener', '"click"', 'textContent'], words: ['addEventListener', 'onclick', '"click"', '"input"', 'textContent', 'value'],
        ref: 'let n = 0;\nconst bouton = document.querySelector("#ajouter");\nbouton.addEventListener("click", () => {\n  n++;\n  document.querySelector("#total").textContent = n;\n});',
        hidden: [{ events: [], label: 'aucun clic' }, { events: [{ type: 'click', target: '#ajouter' }, { type: 'click', target: '#ajouter' }, { type: 'click', target: '#ajouter' }, { type: 'click', target: '#ajouter' }, { type: 'click', target: '#ajouter' }], label: 'cinq clics' }],
        hints: ['Le bouton écoute l\'événement « click » ; à chaque clic, le texte de #total reçoit n.', 'bouton.addEventListener("click", () => {\n  n++;\n  document.querySelector("#total").textContent = …;\n});']
      },
      reparer: {
        kind: 'repair', ask: 'Chaque clic sur « Ajouter » doit ajouter au total le nombre tapé dans le champ. Le visiteur tape 3 et clique : la page affiche « 03 » au lieu de « 3 ». Répare-la.',
        page: '<input id="nombre"><button id="ajouter">Ajouter</button><p>Total : <span id="total">0</span></p>',
        events: [{ type: 'input', target: '#nombre', value: '3' }, { type: 'click', target: '#ajouter' }],
        starter: 'let total = 0;\nconst champ = document.querySelector("#nombre");\ndocument.querySelector("#ajouter").addEventListener("click", () => {\n  total = total + champ.value;\n  document.querySelector("#total").textContent = total;\n});',
        ref: 'let total = 0;\nconst champ = document.querySelector("#nombre");\ndocument.querySelector("#ajouter").addEventListener("click", () => {\n  total = total + Number(champ.value);\n  document.querySelector("#total").textContent = total;\n});',
        hidden: [{ events: [{ type: 'input', target: '#nombre', value: '3' }, { type: 'click', target: '#ajouter' }, { type: 'input', target: '#nombre', value: '5' }, { type: 'click', target: '#ajouter' }], label: '3, clic, puis 5, clic' }, { events: [{ type: 'input', target: '#nombre', value: '12' }, { type: 'click', target: '#ajouter' }, { type: 'click', target: '#ajouter' }], label: '12, puis deux clics' }, { events: [], label: 'aucun clic' }],
        traps: ['let total = 0;\nconst champ = document.querySelector("#nombre");\ndocument.querySelector("#ajouter").addEventListener("click", () => {\n  total = Number(champ.value);\n  document.querySelector("#total").textContent = total;\n});'],
        ir: [CONCAT, { re: /total\s*=\s*Number\(\s*champ\.value\s*\)\s*;/, text: 'Le total est remplacé par le nombre tapé au lieu de s’y ajouter : <code>total = total + Number(champ.value)</code>.' }],
        hints: ['champ.value est un texte : 0 + "3" colle et donne « 03 ». Convertis la saisie en nombre avant de l\'ajouter.', 'total = total + Number(…);']
      },
      ecrire1: {
        kind: 'write', ask: 'Quand le visiteur tape dans le champ #nom, le paragraphe #salut affiche « Bonjour Léa » avec ce qu\'il a tapé ; si le champ est vide, « Bonjour visiteur ».',
        page: '<input id="nom"><p id="salut">Bonjour visiteur</p>',
        events: [{ type: 'input', target: '#nom', value: 'Léa' }],
        ref: 'const champ = document.querySelector("#nom");\nconst salut = document.querySelector("#salut");\nchamp.addEventListener("input", () => {\n  if (champ.value === "") {\n    salut.textContent = "Bonjour visiteur";\n  } else {\n    salut.textContent = `Bonjour ${champ.value}`;\n  }\n});',
        hidden: [{ events: [{ type: 'input', target: '#nom', value: 'Tom' }, { type: 'input', target: '#nom', value: '' }], label: 'Tom, puis le visiteur efface tout' }, { events: [{ type: 'input', target: '#nom', value: '<b>Zoé</b>' }], label: 'un nom qui contient <b>' }, { events: [{ type: 'input', target: '#nom', value: 'Inès' }] }],
        traps: ['const champ = document.querySelector("#nom");\nconst salut = document.querySelector("#salut");\nchamp.addEventListener("input", () => {\n  salut.textContent = `Bonjour ${champ.value}`;\n});', 'const champ = document.querySelector("#nom");\nconst salut = document.querySelector("#salut");\nchamp.addEventListener("input", () => {\n  if (champ.value === "") {\n    salut.innerHTML = "Bonjour visiteur";\n  } else {\n    salut.innerHTML = `Bonjour ${champ.value}`;\n  }\n});'],
        ir: [INNER, { re: /\?\?/, text: '<code>??</code> ne remplace que <code>null</code> et <code>undefined</code> : un champ vidé vaut <code>""</code>. Teste <code>champ.value === ""</code>.' }, { out: function (o) { return /Bonjour\s*<\/p>/.test(o); }, text: 'Un champ vidé donne « Bonjour » tout seul : teste <code>champ.value === ""</code> et écris « Bonjour visiteur ».' }],
        hints: ['Le champ écoute « input » ; dans la fonction, un if choisit entre « Bonjour visiteur » et « Bonjour » suivi de champ.value, toujours avec textContent.', 'champ.addEventListener("input", () => {\n  if (champ.value === "") {\n    salut.textContent = …;\n  } else {\n    salut.textContent = `Bonjour ${…}`;\n  }\n});']
      },
      ecrire2: {
        kind: 'write', ask: 'Le visiteur tape une quantité de billets dans #qte, puis clique sur #reserver ; un billet coûte prix euros. Affiche dans #resultat « Quantité : 3 · Total : 24 € ». Si la quantité n\'est pas un nombre ou est plus petite que 1 (un champ vide compte pour 0), affiche « Quantité invalide ».',
        page: '<h1>Réservation</h1><input id="qte"><button id="reserver">Réserver</button><p id="resultat"></p>',
        events: [{ type: 'input', target: '#qte', value: '3' }, { type: 'click', target: '#reserver' }],
        ref: `const champ = document.querySelector("#qte");
document.querySelector("#reserver").addEventListener("click", () => {
  const qte = Number(champ.value);
  const resultat = document.querySelector("#resultat");
  if (isNaN(qte) || qte < 1) {
    resultat.textContent = "Quantité invalide";
  } else {
    resultat.textContent = \`Quantité : \${qte} · Total : \${qte * prix} €\`;
  }
});`,
        vars: { prix: 8 },
        hidden: [{ events: [{ type: 'input', target: '#qte', value: '0' }, { type: 'click', target: '#reserver' }], label: 'qte = 0' }, { events: [{ type: 'input', target: '#qte', value: 'abc' }, { type: 'click', target: '#reserver' }], label: 'qte = abc (pas un nombre)' }, { events: [{ type: 'click', target: '#reserver' }], label: 'un clic, champ vide' }, { vars: { prix: 12 }, events: [{ type: 'input', target: '#qte', value: '1' }, { type: 'click', target: '#reserver' }], label: 'qte = 1, billet à 12 €' }],
        traps: [`const champ = document.querySelector("#qte");
document.querySelector("#reserver").addEventListener("click", () => {
  const qte = Number(champ.value);
  const resultat = document.querySelector("#resultat");
  if (qte < 1) {
    resultat.textContent = "Quantité invalide";
  } else {
    resultat.textContent = \`Quantité : \${qte} · Total : \${qte * prix} €\`;
  }
});`, `const champ = document.querySelector("#qte");
document.querySelector("#reserver").addEventListener("click", () => {
  const qte = Number(champ.value);
  const resultat = document.querySelector("#resultat");
  if (isNaN(qte)) {
    resultat.textContent = "Quantité invalide";
  } else {
    resultat.textContent = \`Quantité : \${qte} · Total : \${qte * prix} €\`;
  }
});`],
        ir: [{ out: function (o) { return /Quantité : NaN/.test(o); }, text: '<code>NaN &lt; 1</code> est faux : une comparaison avec <code>NaN</code> est toujours fausse. Teste aussi <code>isNaN(qte)</code>.' }, { out: function (o) { return /Quantité : 0\b/.test(o); }, text: 'Réserver 0 billet n’a pas de sens : ajoute la condition <code>qte &lt; 1</code>.' }, CONCAT],
        hints: ['Convertis la saisie avec Number, puis un seul if : isNaN(qte) || qte < 1.', 'const qte = Number(champ.value);\nif (isNaN(qte) || qte < 1) {\n  resultat.textContent = "Quantité invalide";\n} else {\n  resultat.textContent = `Quantité : ${…} · Total : ${…} €`;\n}']
      },
      ecrire3: {
        kind: 'write', ask: 'À chaque saisie dans le champ #filtre, la liste #specimens ne montre que les li dont le texte contient ce qui est tapé, sans tenir compte des majuscules ; les autres sont cachés (hidden). Champ vide : tous visibles.',
        page: '<input id="filtre"><ul id="specimens"><li>Trilobite</li><li>Loup gris</li><li>Ammonite</li><li>Quartz rose</li></ul>',
        events: [{ type: 'input', target: '#filtre', value: 'ite' }],
        ref: 'const champ = document.querySelector("#filtre");\nchamp.addEventListener("input", () => {\n  const mot = champ.value.toLowerCase();\n  for (const li of document.querySelectorAll("#specimens li")) {\n    li.hidden = !li.textContent.toLowerCase().includes(mot);\n  }\n});',
        hidden: [{ events: [{ type: 'input', target: '#filtre', value: 'ite' }, { type: 'input', target: '#filtre', value: '' }], label: 'ite, puis le visiteur efface tout' }, { events: [{ type: 'input', target: '#filtre', value: 'LOUP' }], label: 'LOUP en majuscules' }, { events: [{ type: 'input', target: '#filtre', value: 'xyz' }], label: 'rien ne correspond' }],
        traps: ['const champ = document.querySelector("#filtre");\nchamp.addEventListener("input", () => {\n  const mot = champ.value.toLowerCase();\n  for (const li of document.querySelectorAll("#specimens li")) {\n    if (!li.textContent.toLowerCase().includes(mot)) {\n      li.hidden = true;\n    }\n  }\n});', 'const champ = document.querySelector("#filtre");\nchamp.addEventListener("input", () => {\n  for (const li of document.querySelectorAll("#specimens li")) {\n    li.hidden = !li.textContent.includes(champ.value);\n  }\n});'],
        ir: [{ out: function (o, code) { return !/hidden\s*=\s*false|hidden\s*=\s*!/.test(code); }, text: 'Un li caché ne réapparaît jamais si tu ne fais que <code>li.hidden = true</code> : quand le texte correspond, il faut aussi <code>li.hidden = false</code>.' }, { out: function (o, code) { return !/toLowerCase|toUpperCase/.test(code); }, text: '« loup » et « Loup » sont deux textes différents : passe les deux en minuscules avec <code>toLowerCase()</code> avant de comparer.' }],
        hints: ['À chaque saisie, parcours les li : chacun est caché si son texte, en minuscules, ne contient pas le mot tapé, en minuscules.', 'champ.addEventListener("input", () => {\n  const mot = champ.value.toLowerCase();\n  for (const li of document.querySelectorAll("#specimens li")) {\n    li.hidden = !…includes(mot);\n  }\n});']
      },
      rappel1: { kind: 'recall' },
      rappel2: { kind: 'recall' }
    }
  });

  C.mastery({
    id: 'M24', chapter: 8, title: 'Événements', covers: ['N52'], draw: 3,
    pool: [
      {
        ask: 'Quand le visiteur tape dans le champ #nom, le paragraphe #salut affiche « Bonjour Léa » avec ce qu\'il a tapé ; champ vide : « Bonjour visiteur ».',
        page: '<input id="nom"><p id="salut">Bonjour visiteur</p>',
        events: [{ type: 'input', target: '#nom', value: 'Léa' }],
        ref: 'const champ = document.querySelector("#nom");\nchamp.addEventListener("input", () => {\n  const nom = champ.value === "" ? "visiteur" : champ.value;\n  document.querySelector("#salut").textContent = `Bonjour ${nom}`;\n});',
        hidden: [{ events: [{ type: 'input', target: '#nom', value: 'Tom' }, { type: 'input', target: '#nom', value: '' }], label: 'Tom, puis champ vidé' }, { events: [{ type: 'input', target: '#nom', value: '<b>Tom</b>' }], label: 'un nom qui contient <b>' }],
        traps: ['const champ = document.querySelector("#nom");\nchamp.addEventListener("input", () => {\n  document.querySelector("#salut").textContent = `Bonjour ${champ.value}`;\n});', 'const champ = document.querySelector("#nom");\nchamp.addEventListener("input", () => {\n  const nom = champ.value === "" ? "visiteur" : champ.value;\n  document.querySelector("#salut").innerHTML = `Bonjour ${nom}`;\n});'],
        ir: [INNER, { out: function (o) { return /Bonjour\s*<\/p>/.test(o); }, text: 'Un champ vidé vaut <code>""</code> : remplace-le par « visiteur ».' }],
        hints: ['Le champ écoute « input » ; le nom affiché est « visiteur » si champ.value est vide, sinon champ.value, avec textContent.', 'champ.addEventListener("input", () => {\n  const nom = champ.value === "" ? "visiteur" : champ.value;\n  document.querySelector("#salut").textContent = `Bonjour ${…}`;\n});']
      },
      {
        ask: 'Un compteur de visiteurs : #plus ajoute 1, #moins retire 1, sans jamais descendre sous 0. Le compteur s\'affiche dans #compteur.',
        page: '<button id="moins">-</button><span id="compteur">0</span><button id="plus">+</button>',
        events: [{ type: 'click', target: '#plus' }, { type: 'click', target: '#plus' }, { type: 'click', target: '#moins' }],
        ref: 'let n = 0;\nconst compteur = document.querySelector("#compteur");\ndocument.querySelector("#plus").addEventListener("click", () => {\n  n++;\n  compteur.textContent = n;\n});\ndocument.querySelector("#moins").addEventListener("click", () => {\n  if (n > 0) {\n    n--;\n  }\n  compteur.textContent = n;\n});',
        hidden: [{ events: [{ type: 'click', target: '#moins' }, { type: 'click', target: '#moins' }, { type: 'click', target: '#plus' }], label: 'deux fois -, puis + : 1' }, { events: [{ type: 'click', target: '#plus' }, { type: 'click', target: '#plus' }, { type: 'click', target: '#plus' }], label: 'trois fois +' }],
        traps: ['let n = 0;\nconst compteur = document.querySelector("#compteur");\ndocument.querySelector("#plus").addEventListener("click", () => {\n  n++;\n  compteur.textContent = n;\n});\ndocument.querySelector("#moins").addEventListener("click", () => {\n  n--;\n  compteur.textContent = n;\n});'],
        ir: [{ out: function (o) { return /-\d/.test(o); }, text: 'Le compteur passe sous 0 : ne retire 1 que si <code>n &gt; 0</code>.' }],
        hints: ['Deux boutons, deux écouteurs, une seule variable n déclarée avant ; « moins » ne retire 1 que si n est plus grand que 0.', 'let n = 0;\ndocument.querySelector("#plus").addEventListener("click", () => { … });\ndocument.querySelector("#moins").addEventListener("click", () => {\n  if (n > 0) {\n    n--;\n  }\n  …\n});']
      },
      {
        ask: 'Le visiteur tape un numéro de page dans #page : le paragraphe #info affiche « Page 2 ». Si le champ est vide ou n\'est pas un nombre, il affiche « Page 1 ».',
        page: '<input id="page"><p id="info">Page 1</p>',
        events: [{ type: 'input', target: '#page', value: '2' }],
        ref: 'const champ = document.querySelector("#page");\nchamp.addEventListener("input", () => {\n  let n = Number(champ.value);\n  if (champ.value === "" || isNaN(n)) {\n    n = 1;\n  }\n  document.querySelector("#info").textContent = `Page ${n}`;\n});',
        hidden: [{ events: [{ type: 'input', target: '#page', value: 'abc' }], label: 'page = abc' }, { events: [{ type: 'input', target: '#page', value: '7' }, { type: 'input', target: '#page', value: '' }], label: '7, puis champ vidé' }, { events: [{ type: 'input', target: '#page', value: '12' }] }],
        traps: ['const champ = document.querySelector("#page");\nchamp.addEventListener("input", () => {\n  let n = Number(champ.value);\n  if (isNaN(n)) {\n    n = 1;\n  }\n  document.querySelector("#info").textContent = `Page ${n}`;\n});'],
        ir: [EMPTY, { out: function (o) { return /Page NaN/.test(o); }, text: '<code>Number("abc")</code> vaut <code>NaN</code> : teste-le avec <code>isNaN(n)</code>.' }],
        hints: ['Convertis avec Number ; un champ vide (Number("") vaut 0) ou NaN donnent la page 1.', 'let n = Number(champ.value);\nif (champ.value === "" || isNaN(n)) {\n  n = 1;\n}\n…textContent = `Page ${n}`;']
      },
      {
        ask: 'Un moteur de recherche : au clic sur #chercher, le paragraphe #resultat affiche « Résultats pour : loup » avec le mot tapé dans #q. Si le champ est vide, il affiche « Tape un mot à chercher. ».',
        page: '<h1>Recherche</h1><input id="q"><button id="chercher">Chercher</button><p id="resultat"></p>',
        events: [{ type: 'input', target: '#q', value: 'loup' }, { type: 'click', target: '#chercher' }],
        ref: 'const champ = document.querySelector("#q");\ndocument.querySelector("#chercher").addEventListener("click", () => {\n  const resultat = document.querySelector("#resultat");\n  if (champ.value === "") {\n    resultat.textContent = "Tape un mot à chercher.";\n  } else {\n    resultat.textContent = `Résultats pour : ${champ.value}`;\n  }\n});',
        hidden: [{ events: [{ type: 'click', target: '#chercher' }], label: 'un clic, champ vide' }, { events: [{ type: 'input', target: '#q', value: '<i>loup</i>' }, { type: 'click', target: '#chercher' }], label: 'un mot qui contient <i>' }],
        traps: ['const champ = document.querySelector("#q");\ndocument.querySelector("#chercher").addEventListener("click", () => {\n  document.querySelector("#resultat").textContent = `Résultats pour : ${champ.value}`;\n});', 'const champ = document.querySelector("#q");\ndocument.querySelector("#chercher").addEventListener("click", () => {\n  const resultat = document.querySelector("#resultat");\n  if (champ.value === "") {\n    resultat.textContent = "Tape un mot à chercher.";\n  } else {\n    resultat.innerHTML = `Résultats pour : ${champ.value}`;\n  }\n});'],
        ir: [INNER, { out: function (o) { return /Résultats pour :\s*<\/p>/.test(o); }, text: 'Un clic avec un champ vide : teste <code>champ.value === ""</code>.' }],
        hints: ['Le bouton écoute « click » ; un if sur champ.value === "" choisit le texte, toujours écrit avec textContent.', 'document.querySelector("#chercher").addEventListener("click", () => {\n  if (champ.value === "") {\n    …\n  } else {\n    …textContent = `Résultats pour : ${champ.value}`;\n  }\n});']
      },
      {
        ask: 'Au clic sur #voir, le titre #fiche affiche le nom du spécimen dont le numéro est tapé dans #numero (la case 1 de noms pour 1). Si le champ est vide ou ne désigne aucune case, il affiche « Spécimen introuvable ».',
        page: '<input id="numero"><button id="voir">Voir</button><h1 id="fiche"></h1>',
        events: [{ type: 'input', target: '#numero', value: '1' }, { type: 'click', target: '#voir' }],
        ref: 'const champ = document.querySelector("#numero");\ndocument.querySelector("#voir").addEventListener("click", () => {\n  const nom = noms[Number(champ.value)];\n  const fiche = document.querySelector("#fiche");\n  if (champ.value === "" || nom === undefined) {\n    fiche.textContent = "Spécimen introuvable";\n  } else {\n    fiche.textContent = nom;\n  }\n});',
        vars: { noms: ['Trilobite', 'Loup gris', 'Quartz rose'] },
        hidden: [{ events: [{ type: 'click', target: '#voir' }], label: 'un clic, champ vide' }, { events: [{ type: 'input', target: '#numero', value: 'abc' }, { type: 'click', target: '#voir' }], label: 'numéro = abc' }, { events: [{ type: 'input', target: '#numero', value: '7' }, { type: 'click', target: '#voir' }], label: 'numéro = 7 : aucune case 7' }, { events: [{ type: 'input', target: '#numero', value: '0' }, { type: 'click', target: '#voir' }], label: 'numéro = 0 : la première case' }],
        traps: ['const champ = document.querySelector("#numero");\ndocument.querySelector("#voir").addEventListener("click", () => {\n  const nom = noms[Number(champ.value)];\n  document.querySelector("#fiche").textContent = nom ?? "Spécimen introuvable";\n});'],
        ir: [{ out: function (o) { return /undefined/.test(o); }, text: 'Une case qui n’existe pas vaut <code>undefined</code> : teste <code>nom === undefined</code>.' }, EMPTY],
        hints: ['noms[Number(champ.value)] vaut undefined pour une case qui n\'existe pas ; un champ vide, lui, donnerait la case 0 : teste-le à part.', 'const nom = noms[Number(champ.value)];\nif (champ.value === "" || nom === undefined) {\n  …\n} else {\n  …\n}']
      },
      {
        ask: 'Au clic sur #enregistrer, le paragraphe #etat affiche « Note enregistrée : 15/20 » avec la note tapée dans #note. Si le champ est vide, n\'est pas un nombre ou sort de 0 à 20, il affiche « Note invalide ».',
        page: '<input id="note"><button id="enregistrer">Enregistrer</button><p id="etat"></p>',
        events: [{ type: 'input', target: '#note', value: '15' }, { type: 'click', target: '#enregistrer' }],
        ref: 'const champ = document.querySelector("#note");\ndocument.querySelector("#enregistrer").addEventListener("click", () => {\n  const note = Number(champ.value);\n  const etat = document.querySelector("#etat");\n  if (champ.value === "" || isNaN(note) || note < 0 || note > 20) {\n    etat.textContent = "Note invalide";\n  } else {\n    etat.textContent = `Note enregistrée : ${note}/20`;\n  }\n});',
        hidden: [{ events: [{ type: 'input', target: '#note', value: '20' }, { type: 'click', target: '#enregistrer' }], label: 'note = 20 : pile la borne' }, { events: [{ type: 'input', target: '#note', value: '21' }, { type: 'click', target: '#enregistrer' }], label: 'note = 21' }, { events: [{ type: 'input', target: '#note', value: 'abc' }, { type: 'click', target: '#enregistrer' }], label: 'note = abc' }, { events: [{ type: 'click', target: '#enregistrer' }], label: 'un clic, champ vide' }],
        traps: ['const champ = document.querySelector("#note");\ndocument.querySelector("#enregistrer").addEventListener("click", () => {\n  const note = Number(champ.value);\n  const etat = document.querySelector("#etat");\n  if (note < 0 || note > 20) {\n    etat.textContent = "Note invalide";\n  } else {\n    etat.textContent = `Note enregistrée : ${note}/20`;\n  }\n});', 'const champ = document.querySelector("#note");\ndocument.querySelector("#enregistrer").addEventListener("click", () => {\n  const note = Number(champ.value);\n  const etat = document.querySelector("#etat");\n  if (champ.value === "" || isNaN(note) || note < 0 || note >= 20) {\n    etat.textContent = "Note invalide";\n  } else {\n    etat.textContent = `Note enregistrée : ${note}/20`;\n  }\n});'],
        ir: [{ re: />=\s*20\b/, text: '20 est une note valide : elle est invalide au-dessus, <code>note &gt; 20</code>.' }, { out: function (o) { return /NaN/.test(o); }, text: 'Une comparaison avec <code>NaN</code> est toujours fausse : <code>NaN</code> passe tes bornes. Teste <code>isNaN(note)</code>.' }, EMPTY],
        hints: ['Un seul if qui refuse tout à la fois : le champ vide, NaN, moins de 0, plus de 20.', 'const note = Number(champ.value);\nif (champ.value === "" || isNaN(note) || note < 0 || note > 20) { … } else { … }']
      },
      {
        ask: 'À chaque saisie dans #min, vide la liste #specimens puis remets-y un li par spécimen qui vaut au moins min euros. Si la saisie n\'est pas un nombre, montre tous les spécimens.',
        page: '<input id="min"><ul id="specimens"></ul>',
        events: [{ type: 'input', target: '#min', value: '400' }],
        ref: 'const champ = document.querySelector("#min");\nconst liste = document.querySelector("#specimens");\nchamp.addEventListener("input", () => {\n  let min = Number(champ.value);\n  if (isNaN(min)) {\n    min = 0;\n  }\n  liste.textContent = "";\n  for (const sp of specimens) {\n    if (sp.valeur >= min) {\n      const li = document.createElement("li");\n      li.textContent = sp.nom;\n      liste.appendChild(li);\n    }\n  }\n});',
        vars: { specimens: [{ nom: 'Trilobite', valeur: 450 }, { nom: 'Loup gris', valeur: 1200 }, { nom: 'Quartz rose', valeur: 80 }, { nom: 'Ammonite', valeur: 300 }] },
        hidden: [{ events: [{ type: 'input', target: '#min', value: 'abc' }], label: 'min = abc : tous' }, { events: [{ type: 'input', target: '#min', value: '400' }, { type: 'input', target: '#min', value: '1200' }], label: '400, puis 1200 : pile la valeur du loup' }],
        traps: ['const champ = document.querySelector("#min");\nconst liste = document.querySelector("#specimens");\nchamp.addEventListener("input", () => {\n  let min = Number(champ.value);\n  if (isNaN(min)) {\n    min = 0;\n  }\n  for (const sp of specimens) {\n    if (sp.valeur >= min) {\n      const li = document.createElement("li");\n      li.textContent = sp.nom;\n      liste.appendChild(li);\n    }\n  }\n});', 'const champ = document.querySelector("#min");\nconst liste = document.querySelector("#specimens");\nchamp.addEventListener("input", () => {\n  let min = Number(champ.value);\n  if (isNaN(min)) {\n    min = 0;\n  }\n  liste.textContent = "";\n  for (const sp of specimens) {\n    if (sp.valeur > min) {\n      const li = document.createElement("li");\n      li.textContent = sp.nom;\n      liste.appendChild(li);\n    }\n  }\n});'],
        ir: [{ re: /valeur\s*>\s*[^=]/, text: '« Au moins min » comprend min : c’est <code>&gt;=</code>.' }, { out: function (o, code) { return !/textContent\s*=\s*""/.test(code); }, text: 'La liste n’est pas vidée : à la deuxième saisie, les li de la première restent. Commence par <code>liste.textContent = ""</code>.' }],
        hints: ['À chaque saisie : convertis min (0 si ce n\'est pas un nombre), vide la liste avec textContent = "", puis ajoute un li par spécimen gardé.', 'let min = Number(champ.value);\nif (isNaN(min)) {\n  min = 0;\n}\nliste.textContent = "";\nfor (const sp of specimens) {\n  if (sp.valeur >= min) {\n    …\n  }\n}']
      },
      {
        ask: 'Au clic sur #inscrire, ajoute à la liste #inscrits un li avec le prénom tapé dans #prenom, puis vide le champ. Un clic avec le champ vide n\'ajoute rien.',
        page: '<input id="prenom"><button id="inscrire">Inscrire</button><ul id="inscrits"></ul>',
        events: [{ type: 'input', target: '#prenom', value: 'Léa' }, { type: 'click', target: '#inscrire' }],
        ref: 'const champ = document.querySelector("#prenom");\ndocument.querySelector("#inscrire").addEventListener("click", () => {\n  if (champ.value !== "") {\n    const li = document.createElement("li");\n    li.textContent = champ.value;\n    document.querySelector("#inscrits").appendChild(li);\n    champ.value = "";\n  }\n});',
        hidden: [{ events: [{ type: 'input', target: '#prenom', value: 'Léa' }, { type: 'click', target: '#inscrire' }, { type: 'click', target: '#inscrire' }, { type: 'input', target: '#prenom', value: 'Tom' }, { type: 'click', target: '#inscrire' }], label: 'Léa, deux clics, puis Tom' }, { events: [{ type: 'input', target: '#prenom', value: '<b>Zoé</b>' }, { type: 'click', target: '#inscrire' }], label: 'un prénom qui contient <b>' }],
        traps: ['const champ = document.querySelector("#prenom");\ndocument.querySelector("#inscrire").addEventListener("click", () => {\n  const li = document.createElement("li");\n  li.textContent = champ.value;\n  document.querySelector("#inscrits").appendChild(li);\n  champ.value = "";\n});', 'const champ = document.querySelector("#prenom");\ndocument.querySelector("#inscrire").addEventListener("click", () => {\n  if (champ.value !== "") {\n    const li = document.createElement("li");\n    li.innerHTML = champ.value;\n    document.querySelector("#inscrits").appendChild(li);\n    champ.value = "";\n  }\n});'],
        ir: [INNER, { out: function (o) { return /<li><\/li>/.test(o); }, text: 'Un clic avec un champ vide ajoute un li vide : n’ajoute que si <code>champ.value !== ""</code>.' }],
        hints: ['Dans l\'écouteur du clic : si le champ n\'est pas vide, fabrique un li avec textContent, accroche-le, puis champ.value = "".', 'if (champ.value !== "") {\n  const li = document.createElement("li");\n  li.textContent = champ.value;\n  …appendChild(li);\n  champ.value = "";\n}']
      },
      {
        ask: 'Au clic sur #carte, le paragraphe #resultat affiche « Carte de Léa Martin » avec les champs #prenom et #nom ; un champ vide est remplacé par « ? ».',
        page: '<input id="prenom"><input id="nom"><button id="carte">Carte</button><p id="resultat"></p>',
        events: [{ type: 'input', target: '#prenom', value: 'Léa' }, { type: 'input', target: '#nom', value: 'Martin' }, { type: 'click', target: '#carte' }],
        ref: 'const prenom = document.querySelector("#prenom");\nconst nom = document.querySelector("#nom");\ndocument.querySelector("#carte").addEventListener("click", () => {\n  const p = prenom.value === "" ? "?" : prenom.value;\n  const n = nom.value === "" ? "?" : nom.value;\n  document.querySelector("#resultat").textContent = `Carte de ${p} ${n}`;\n});',
        hidden: [{ events: [{ type: 'input', target: '#prenom', value: 'Tom' }, { type: 'click', target: '#carte' }], label: 'nom vide' }, { events: [{ type: 'input', target: '#prenom', value: '<b>Zoé</b>' }, { type: 'input', target: '#nom', value: 'Durand & fils' }, { type: 'click', target: '#carte' }], label: 'du HTML et un & dans les champs' }],
        traps: ['const prenom = document.querySelector("#prenom");\nconst nom = document.querySelector("#nom");\ndocument.querySelector("#carte").addEventListener("click", () => {\n  document.querySelector("#resultat").textContent = `Carte de ${prenom.value} ${nom.value}`;\n});', 'const prenom = document.querySelector("#prenom");\nconst nom = document.querySelector("#nom");\ndocument.querySelector("#carte").addEventListener("click", () => {\n  const p = prenom.value === "" ? "?" : prenom.value;\n  const n = nom.value === "" ? "?" : nom.value;\n  document.querySelector("#resultat").innerHTML = `Carte de ${p} ${n}`;\n});'],
        ir: [INNER, { out: function (o) { return /Carte de \S*\s*<\/p>/.test(o); }, text: 'Un champ vide doit être remplacé par « ? » : teste chaque champ avec <code>=== ""</code>.' }],
        hints: ['Pour chaque champ, « ? » s\'il est vide, sinon sa valeur ; puis un seul textContent.', 'const p = prenom.value === "" ? "?" : prenom.value;\nconst n = …;\ndocument.querySelector("#resultat").textContent = `Carte de ${p} ${n}`;']
      }
    ]
  });

  /* The final test: twelve programs drawn from the mastery pools of every chapter, nine of them on the
     core (conditions, loops, arrays), timed, passed at ten. */
  C.final({ id: 'FIN', chapter: 8, title: 'L\'épreuve finale', seconds: 3600, perChapter: { 1: 1, 2: 3, 3: 2, 4: 2, 5: 2, 6: 1, 8: 1 } });
})(window.JPPContent);
