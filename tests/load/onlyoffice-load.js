// Lot 0 of the collaborative documents: N simultaneous editing sessions on one document.
//
// It creates a fresh Word document in Formatool, opens it N times (one tab each, all signed in as the
// same account), and in every tab types its own marker [S01]...[S25] then keeps typing for a while.
// Then it closes everything, waits for OnlyOffice's save, downloads the document and checks that
// every marker is in it: a session OnlyOffice had opened read-only (the old 20-connection limit)
// could not have written its marker.
//
// One machine cannot carry 25 editors (a browser tab of OnlyOffice weighs several hundred MB), so
// the sessions are spread over several machines on the same document:
//
//   1. one machine creates the document and prints its number:
//        BASE_URL=https://formatool.example.org LOGIN=admin PASSWORD=... MODE=create node onlyoffice-load.js
//   2. every machine opens its share of the sessions, at the same time, each with its own range:
//        ... MODE=sessions DOC_ID=12 FIRST=1  SESSIONS=5 node onlyoffice-load.js   (machine 1: S01-S05)
//        ... MODE=sessions DOC_ID=12 FIRST=6  SESSIONS=5 node onlyoffice-load.js   (machine 2: S06-S10)
//        ...
//   3. once every machine has finished, one checks the saved document holds every marker:
//        ... MODE=verify DOC_ID=12 TOTAL=25 node onlyoffice-load.js
//
// MODE=all (the default) does the three on one machine, for a small run.
// Optional: MINUTES=3 (typing time), HEADLESS=0 (see the windows), STAGGER_MS=1500 (between openings)

const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');

const BASE = (process.env.BASE_URL || 'http://localhost').replace(/\/$/, '');
const LOGIN = process.env.LOGIN || 'admin';
const PASSWORD = process.env.PASSWORD || 'password';
const MODE = process.env.MODE || 'all';
const SESSIONS = parseInt(process.env.SESSIONS || '25', 10);
const FIRST = parseInt(process.env.FIRST || '1', 10);
const TOTAL = parseInt(process.env.TOTAL || String(FIRST + SESSIONS - 1), 10);
const MINUTES = parseFloat(process.env.MINUTES || '3');
const STAGGER = parseInt(process.env.STAGGER_MS || '1500', 10);
const HEADLESS = process.env.HEADLESS !== '0';

const marker = (i) => `[S${String(i).padStart(2, '0')}]`;
const log = (...a) => console.log(new Date().toISOString().slice(11, 19), ...a);

(async () => {
    const browser = await chromium.launch({ headless: HEADLESS, args: ['--no-sandbox'] });
    const context = await browser.newContext({ viewport: { width: 1024, height: 700 } });

    // Sign in once: every tab shares the session cookie.
    const first = await context.newPage();
    await first.goto(`${BASE}/login`);
    await first.fill('input[name="_username"]', LOGIN);
    await first.fill('input[name="_password"]', PASSWORD);
    await Promise.all([first.waitForURL((u) => !u.pathname.includes('/login')), first.click('button[type="submit"]')]);

    let id = process.env.DOC_ID || '';
    if ('create' === MODE || 'all' === MODE) {
        const title = `Test de charge ${new Date().toISOString().slice(0, 16).replace('T', ' ')}`;
        await first.goto(`${BASE}/collaborative-documents/new`);
        await first.fill('input[name="collaborative_document[title]"]', title);
        await Promise.all([first.waitForURL(/\/collaborative-documents\/\d+$/), first.click('text=Créer le document')]);
        id = first.url().match(/(\d+)$/)[1];
        log(`Document « ${title} » créé : DOC_ID=${id}`);
        if ('create' === MODE) {
            await browser.close();
            return;
        }
    }
    if (!id) {
        throw new Error('DOC_ID manquant.');
    }
    await first.close();
    if ('verify' === MODE) {
        process.exit(await verify(context, id, 1, TOTAL, null));
    }
    log(`Ouverture de ${SESSIONS} sessions (${marker(FIRST)} à ${marker(FIRST + SESSIONS - 1)}) sur le document ${id}…`);

    const results = [];
    const pages = [];
    for (let i = FIRST; i < FIRST + SESSIONS; i++) {
        const page = await context.newPage();
        pages.push(page);
        results[i] = { opened: false, readOnlyWarning: false, typed: false };
        (async () => {
            try {
                await page.goto(`${BASE}/collaborative-documents/${id}/edit`);
                const frameEl = await page.waitForSelector('iframe[name="frameEditor"]', { timeout: 120000 });
                const frame = await frameEl.contentFrame();
                await frame.waitForSelector('#editor_sdk', { timeout: 180000 });
                await page.waitForTimeout(4000);
                results[i].opened = true;
                // The Community edition's old limit opened the editor in viewing mode with a dialog:
                // report the text of any dialog OnlyOffice shows, rather than guess at its wording.
                results[i].dialog = (await frame.$$eval('.asc-window', (els) => els
                    .filter((el) => el.offsetParent !== null)
                    .map((el) => el.innerText.replace(/\s+/g, ' ').trim())
                    .filter(Boolean)
                    .join(' | ')).catch(() => '')) || '';
                results[i].readOnlyWarning = '' !== results[i].dialog;
                await frameEl.click({ position: { x: 512, y: 380 } });
                await page.keyboard.press('Control+End');
                await page.keyboard.type(` ${marker(i)} `, { delay: 40 });
                results[i].typed = true;
                log(`${marker(i)} ouverte et écrite${results[i].dialog ? ` — fenêtre affichée par OnlyOffice : « ${results[i].dialog.slice(0, 200)} »` : ''}`);
            } catch (e) {
                log(`${marker(i)} ÉCHEC : ${e.message.split('\n')[0]}`);
            }
        })();
        await new Promise((r) => setTimeout(r, STAGGER));
    }

    // Keep every session writing for a while, one character every ~10 s per tab.
    const until = Date.now() + MINUTES * 60000;
    log(`Toutes les sessions sont lancées ; activité pendant ${MINUTES} min. Relevez la RAM et le CPU de la VM maintenant.`);
    while (Date.now() < until) {
        await new Promise((r) => setTimeout(r, 10000));
        await Promise.all(pages.map((p, k) => results[FIRST + k].typed ? p.keyboard.type('.', { delay: 20 }).catch(() => {}) : null));
    }

    log('Fermeture des sessions.');
    for (const p of pages) await p.close().catch(() => {});
    if ('sessions' === MODE) {
        log(`Terminé. Quand toutes les machines ont fini : MODE=verify DOC_ID=${id} TOTAL=<nombre total de sessions>`);
        await browser.close();
        return;
    }
    log('Attente de l\'enregistrement…');
    await new Promise((r) => setTimeout(r, 45000));
    process.exit(await verify(context, id, FIRST, FIRST + SESSIONS - 1, results));
})().catch((e) => { console.error(e); process.exit(2); });

// Downloads the document as Formatool now holds it and looks for every marker in it.
async function verify(context, id, from, to, results) {
    const reader = await context.newPage();
    const response = await reader.request.get(`${BASE}/collaborative-documents/${id}/download`);
    const file = `charge-${id}.docx`;
    fs.writeFileSync(file, await response.body());
    let xml = '';
    try {
        xml = execFileSync('unzip', ['-p', file, 'word/document.xml'], { encoding: 'utf8', maxBuffer: 64 << 20 });
    } catch (e) {
        log(`Impossible de lire ${file} : ${e.message.split('\n')[0]}`);
    }
    const plain = xml.replace(/<[^>]+>/g, '');
    let ok = 0;
    console.log(results ? '\nSession  ouverte  écrite  présente dans le document' : '\nSession  présente dans le document');
    for (let i = from; i <= to; i++) {
        const present = plain.includes(marker(i));
        if (present) ok++;
        const r = results && results[i];
        console.log(r
            ? `${marker(i)}    ${r.opened ? 'oui' : 'NON'}      ${r.typed ? 'oui' : 'NON'}     ${present ? 'oui' : 'NON'}${r.dialog ? '   (une fenêtre s\'est affichée, voir plus haut)' : ''}`
            : `${marker(i)}    ${present ? 'oui' : 'NON'}`);
    }
    const total = to - from + 1;
    console.log(`\n${ok}/${total} sessions ont écrit dans le document. ${ok === total ? 'RÉUSSI' : 'ÉCHEC'} (fichier : ${file})`);
    await context.browser().close();
    return ok === total ? 0 : 1;
}
