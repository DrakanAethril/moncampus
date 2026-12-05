/* JavaScript pas à pas — the notebook, chapter 8 « JavaScript dans une page »: one fiche per notion of the
   chapter and the functions and methods of the page it introduces (content.js, « Mon carnet »). Examples run
   in a page (`page`), and may be sent events (`events`), like the chapter's exercises. */
(function (C) {
  'use strict';

  C.fiche({
    notion: 'dom',
    rule: 'const titre = document.querySelector("#titre");\ntitre.textContent = "Salle R2";\ntitre.classList.add("alerte");\nconst li = document.createElement("li");\nli.textContent = "R1";\nliste.appendChild(li);',
    points: [
      '`document.querySelector("…")` donne le **premier** élément de la page qui correspond au sélecteur CSS (`"#id"`, `".classe"`, `"li"`, `"#notes li"`), ou `null` s\'il n\'y en a aucun.',
      '`document.querySelectorAll("…")` les donne **tous**, à parcourir avec `for (const el of …)`.',
      '`el.textContent` est le texte de l\'élément : on le lit ou on le remplace. C\'est toujours un **texte** ; `el.classList.add("c")` ajoute une classe sans enlever les autres, `el.hidden = true` le cache.',
      'Pour ajouter un élément : `document.createElement("li")` le fabrique, hors de la page ; `parent.appendChild(li)` l\'accroche à la fin de `parent`.'
    ],
    page: '<h1 id="titre">Muséum</h1><ul id="salles"></ul>',
    example: 'document.querySelector("#titre").textContent = "Salles ouvertes";\nconst liste = document.querySelector("#salles");\nfor (const s of ["R1", "R2"]) {\n  const li = document.createElement("li");\n  li.textContent = s;\n  liste.appendChild(li);\n}\nliste.classList.add("ouvertes");',
    traps: [
      '« Cannot set properties of null (setting \'textContent\') » : `querySelector` n\'a rien trouvé. Vérifie le sélecteur, son `#` ou son `.`, et l\'orthographe de l\'id.',
      'Un `li` créé une seule fois, avant la boucle, n\'est qu\'à un endroit à la fois : `appendChild` le **déplace** à chaque tour, et il n\'en reste qu\'un. Crée-le **dans** la boucle.',
      '`textContent` est un texte : `p.textContent + 2` colle « 2 » au bout. Pour calculer, `Number(p.textContent) + 2`.'
    ],
    fns: ['document.querySelector', 'document.querySelectorAll', 'classList.add', 'document.createElement', 'appendChild']
  });

  C.fiche({
    notion: 'evenements',
    rule: 'bouton.addEventListener("click", () => {\n  // runs at each click\n});\nchamp.addEventListener("input", () => {\n  const n = Number(champ.value);\n  sortie.textContent = `Bonjour ${champ.value}`;\n});',
    points: [
      '`el.addEventListener("click", fonction)` : la fonction n\'est pas exécutée tout de suite, mais **à chaque clic** sur l\'élément. Pour un champ, l\'événement est `"input"`, à chaque modification.',
      'Une variable déclarée **hors** de la fonction (`let total = 0;`) garde sa valeur d\'un clic à l\'autre.',
      '`champ.value` est ce qui est écrit dans le champ, **toujours un texte** : `Number(champ.value)` avant de calculer. `Number("abc")` vaut `NaN` (`isNaN(n)`), `Number("")` vaut 0.',
      'Pour afficher ce que le visiteur a tapé : **`textContent`**, jamais `innerHTML`, qui lirait le texte comme du HTML.'
    ],
    page: '<input id="qte"><button id="ajouter">Ajouter</button><p>Total : <span id="total">0</span></p>',
    events: [{ type: 'input', target: '#qte', value: '3' }, { type: 'click', target: '#ajouter' }, { type: 'click', target: '#ajouter' }],
    example: 'let total = 0;\nconst champ = document.querySelector("#qte");\ndocument.querySelector("#ajouter").addEventListener("click", () => {\n  total = total + Number(champ.value);\n  document.querySelector("#total").textContent = total;\n});',
    traps: [
      '`total + champ.value` colle au lieu d\'additionner : 0 puis « 3 » donne « 03 ». Écris `total + Number(champ.value)`.',
      'Une comparaison avec `NaN` est toujours fausse : `NaN < 1` est faux, donc « abc » passe un test `if (n < 1)`. Teste aussi `isNaN(n)`, et le champ vide avec `champ.value === ""`.',
      '`el.innerHTML = champ.value` transforme `<b>` ou `<script>` tapés par le visiteur en vraies balises (faille XSS). Écris `el.textContent = champ.value`.',
      'Déclarer le compteur **dans** la fonction le remet à zéro à chaque clic.'
    ],
    fns: ['addEventListener']
  });

  C.fn({ name: 'document.querySelector', notion: 'dom', sig: 'document.querySelector(selecteur)', does: 'Renvoie le **premier** élément de la page qui correspond au sélecteur CSS (`"#id"`, `".classe"`, `"li"`, `"#liste li"`), ou `null` s\'il n\'en trouve aucun.', page: '<p class="salle">R1</p><p class="salle">R2</p><p id="etat"></p>', example: 'const p = document.querySelector(".salle");\ndocument.querySelector("#etat").textContent = `Première salle : ${p.textContent}`;', note: 'Un élément aussi a sa méthode `querySelector`, qui cherche seulement à l\'intérieur de lui.' });
  C.fn({ name: 'document.querySelectorAll', notion: 'dom', sig: 'document.querySelectorAll(selecteur)', does: 'Renvoie **tous** les éléments qui correspondent au sélecteur, dans l\'ordre de la page : une liste qui a une `length` et se parcourt avec `for…of` ou `forEach`.', page: '<ul><li>14</li><li>8</li><li>17</li></ul>', example: 'for (const li of document.querySelectorAll("li")) {\n  if (Number(li.textContent) < 10) {\n    li.classList.add("alerte");\n  }\n}', note: 'Rien ne correspond ? La liste est vide (`length` vaut 0), jamais `null`.' });
  C.fn({ name: 'classList.add', notion: 'dom', sig: 'el.classList.add(classe)', does: 'Ajoute une classe à l\'élément, **sans enlever** celles qu\'il a déjà. `classList.remove(classe)` en retire une, `classList.toggle(classe)` l\'ajoute ou la retire, `classList.contains(classe)` dit si elle y est.', page: '<p id="etat" class="salle">R2 fermée</p>', example: 'const p = document.querySelector("#etat");\np.classList.add("alerte");\np.classList.remove("salle");', note: '`el.className = "alerte"` remplacerait toutes les classes d\'un coup.' });
  C.fn({ name: 'document.createElement', notion: 'dom', sig: 'document.createElement(balise)', does: 'Fabrique un nouvel élément vide (`"li"`, `"tr"`, `"td"`, `"option"`…). Il n\'est pas encore dans la page : il faut l\'y accrocher avec `appendChild`.', page: '<ul id="liste"></ul>', example: 'const li = document.createElement("li");\nli.textContent = "Trilobite";\ndocument.querySelector("#liste").appendChild(li);', note: 'Un élément fabriqué une fois n\'existe qu\'une fois : pour trois lignes, trois `createElement`.' });
  C.fn({ name: 'appendChild', notion: 'dom', sig: 'parent.appendChild(element)', does: 'Accroche l\'élément **à la fin** de `parent`. Si l\'élément était déjà dans la page, il est **déplacé**, pas copié.', page: '<table id="notes"></table>', example: 'const tr = document.createElement("tr");\nconst td = document.createElement("td");\ntd.textContent = "Léa";\ntr.appendChild(td);\ndocument.querySelector("#notes").appendChild(tr);', note: '`parent.append("texte", el)` accepte aussi du texte ; `el.remove()` retire un élément de la page.' });
  C.fn({ name: 'addEventListener', notion: 'evenements', sig: 'el.addEventListener(evenement, fonction)', does: 'Demande à l\'élément d\'exécuter la fonction **chaque fois** que l\'événement arrive : `"click"` (un clic), `"input"` (une modification d\'un champ). La fonction reçoit l\'événement, dont `target` est l\'élément touché.', page: '<button id="plus">+1</button><p id="total">0</p>', events: [{ type: 'click', target: '#plus' }, { type: 'click', target: '#plus' }], example: 'let n = 0;\ndocument.querySelector("#plus").addEventListener("click", () => {\n  n++;\n  document.querySelector("#total").textContent = n;\n});', note: 'On donne la fonction sans l\'appeler : `addEventListener("click", ajouter)`, pas `ajouter()`.' });
})(window.JPPContent);
