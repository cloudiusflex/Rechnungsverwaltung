// Rückfrage vor dem Löschen
document.addEventListener('submit', (e) => {
    const frage = e.target.dataset.bestaetigen;
    if (frage && !confirm(frage)) return e.preventDefault();
    // Ein Doppelklick würde sonst eine Zahlung oder einen Antrag zweimal anlegen.
    if (e.target.method !== 'post') return;
    if (e.target.dataset.gesendet) {
        e.preventDefault();
        if (!e.target.querySelector('[data-wartet]')) {
            const p = document.createElement('p');
            p.className = 'meldung hinweis';
            p.dataset.wartet = '';
            p.setAttribute('role', 'status');
            p.textContent = 'Wird schon gespeichert. Dauert es zu lange, bitte die Seite neu laden und prüfen, ob der Eintrag da ist.';
            e.target.append(p);
        }
        return;
    }
    e.target.dataset.gesendet = 'ja';
});
// Mit „Zurück“ kommt die Seite samt Sperre wieder.
window.addEventListener('pageshow', (e) => {
    // Ein Formular aus dem Zwischenspeicher kennt nur den alten Stand und würde beim Speichern abgewiesen.
    if (e.persisted && document.querySelector('[data-stand]')) return location.reload();
    for (const form of document.forms) delete form.dataset.gesendet;
    document.querySelectorAll('[data-wartet]').forEach((p) => p.remove());
});

// Suche in Listen: Alle Wörter müssen vorkommen, Beträge gehen mit und ohne Tausenderpunkt.
const ohnePunkte = (text) => text.toLowerCase().replace(/(\d)\.(?=\d{3}(?!\d))/g, '$1');
const passt = (text, suche) => ohnePunkte(suche).split(/\s+/).every((wort, i) => ohnePunkte(text).includes(wort) || text.toLowerCase().includes(suche.toLowerCase().split(/\s+/)[i]));

// Listen filtern
for (const feld of document.querySelectorAll('[data-filter]')) {
    const zeilen = [...document.querySelector(feld.dataset.filter).children];
    const texte = zeilen.map((zeile) => zeile.textContent);
    const filtern = () => {
        const suche = feld.value.trim();
        zeilen.forEach((zeile, i) => { zeile.hidden = !passt(texte[i], suche); });
        document.querySelector('[data-leer]').hidden = zeilen.some((zeile) => !zeile.hidden);
    };
    feld.addEventListener('input', filtern);
    // Nach „Zurück“ füllt der Browser das Suchfeld wieder aus.
    window.addEventListener('pageshow', filtern);
    feld.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
}

// Gesamtsumme der Erstattung mitrechnen. Maßgeblich bleibt die Rechnung auf dem Server.
const summe = document.querySelector('[data-summe]');
if (summe) {
    const felder = [...document.querySelectorAll('[data-summand]')];
    const cent = (text) => {
        const t = text.replace(/[€\s]/g, '');
        const m = t.match(/^(\d{1,3}(?:\.\d{3})+)(?:,(\d{1,2}))?$/) ?? t.match(/^(\d+)(?:[.,](\d{1,2}))?$/);
        return m ? Number(m[1].replaceAll('.', '')) * 100 + Number((m[2] ?? '').padEnd(2, '0')) : 0;
    };
    const rechnen = () => {
        const gesamt = felder.reduce((s, f) => s + cent(f.value), 0);
        summe.textContent = (gesamt / 100).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' });
    };
    felder.forEach((f) => f.addEventListener('input', rechnen));
    rechnen();
}

// Datei aus der Samba-Freigabe auswählen
for (const knopf of document.querySelectorAll('[data-dateiauswahl]')) {
    const ziel = document.getElementById(knopf.dataset.ziel);
    const liste = knopf.parentElement.nextElementSibling;

    const eintrag = (text, klasse, aktion) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = klasse;
        b.textContent = text;
        b.addEventListener('click', aktion);
        liste.append(b);
    };
    const hinweis = (text) => {
        const p = document.createElement('p');
        p.textContent = text;
        liste.append(p);
    };
    const zeigen = async (teile) => {
        let inhalt;
        try {
            const antwort = await fetch(`${knopf.dataset.dateiauswahl}?ordner=${encodeURIComponent(teile.join('/'))}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            // Nach Ablauf der Anmeldung kommt statt JSON die Anmeldeseite.
            inhalt = antwort.redirected ? { fehler: 'Bitte neu anmelden.' } : await antwort.json();
        } catch {
            inhalt = { fehler: 'Der Ordner konnte nicht geladen werden.' };
        }
        liste.replaceChildren();
        liste.hidden = false;
        hinweis(knopf.dataset.freigabe + teile.join('\\'));
        if (teile.length) eintrag('Übergeordneter Ordner', 'ordner', () => zeigen(teile.slice(0, -1)));
        if (inhalt.fehler) return hinweis(inhalt.fehler);
        for (const name of inhalt.ordner) eintrag(`${name}\\`, 'ordner', () => zeigen([...teile, name]));
        for (const name of inhalt.dateien) {
            eintrag(name, 'datei', () => {
                ziel.value = knopf.dataset.freigabe + [...teile, name].join('\\');
                liste.hidden = true;
                ziel.focus();
            });
        }
        if (!inhalt.ordner.length && !inhalt.dateien.length) hinweis('Dieser Ordner ist leer.');
    };
    knopf.addEventListener('click', () => { liste.hidden ? zeigen([]) : (liste.hidden = true); });
}

// Bankverbindung eines bekannten Zahlungsempfängers übernehmen, eigene Eingaben bleiben stehen
const empfaenger = document.querySelector('[data-empfaenger]');
const gespeichert = () => [...empfaenger.list.options].find((o) => o.value.toLowerCase() === empfaenger.value.trim().toLowerCase());
const kontofelder = ['kontoinhaber', 'kontonummer'].map((name) => [name, empfaenger?.form.querySelector(`[name$="[${name}]"]`)]);
if (empfaenger?.value) {
    // Beim Bearbeiten gilt ein Konto als übernommen, wenn es dem des bisherigen Empfängers gleicht.
    for (const [name, feld] of kontofelder) if (feld.value && feld.value === gespeichert()?.dataset[name]) feld.dataset.vorschlag = feld.value;
}
empfaenger?.addEventListener('change', () => {
    const treffer = gespeichert();
    for (const [name, feld] of kontofelder) {
        if (!feld.value || feld.value === feld.dataset.vorschlag) feld.value = feld.dataset.vorschlag = treffer?.dataset[name] ?? '';
    }
});

// Rechnungen für einen Antrag auswählen: zeigt, was beim gewählten Kostenträger noch nicht eingereicht ist.
// Angekreuzte Rechnungen bleiben immer sichtbar, weil sie mitgespeichert werden.
const suche = document.querySelector('[data-auswahl]');
if (suche) {
    const zeilen = [...document.querySelectorAll(`${suche.dataset.auswahl} label`)];
    const traeger = document.getElementById(suche.dataset.kostentraeger);
    const alle = document.querySelector('[data-alle]');
    const texte = new Map(zeilen.map((zeile) => [zeile, zeile.textContent]));
    const zeigen = () => {
        const text = suche.value.trim();
        let anzahl = 0, cent = 0, sichtbar = 0;
        for (const zeile of zeilen) {
            const kreuz = zeile.querySelector('input');
            const erledigt = traeger.value !== '' && kreuz.dataset.erledigt.split(' ').includes(traeger.value);
            const hinweis = zeile.querySelector('em');
            hinweis.hidden = !erledigt;
            hinweis.textContent = kreuz.dataset.fremd.split(' ').includes(traeger.value) ? 'nach Rechnungsdatum nicht zuständig' : 'schon eingereicht oder abgewählt';
            zeile.hidden = !kreuz.checked && ((erledigt && !alle.checked) || !passt(texte.get(zeile), text));
            if (!zeile.hidden) sichtbar++;
            if (kreuz.checked) { anzahl++; cent += Number(kreuz.dataset.cent); }
        }
        document.querySelector('[data-leer]').hidden = sichtbar > 0;
        const euro = (cent / 100).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' });
        document.querySelector('[data-auswahlsumme]').textContent = `${anzahl} ausgewählt, zusammen ${euro}`;
    };
    suche.addEventListener('input', zeigen);
    suche.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    for (const feld of [traeger, alle, ...zeilen.map((z) => z.querySelector('input'))]) feld.addEventListener('change', zeigen);
    // Bei einem neuen Antrag nach der Wahl des Kostenträgers abhaken, was dort schon erledigt ist, sonst würde es doppelt eingereicht.
    let abgehakt = [];
    traeger.addEventListener('change', () => {
        for (const kreuz of abgehakt) kreuz.checked = true;
        abgehakt = traeger.value === '' || alle.checked || !('neu' in suche.dataset) ? [] : zeilen.map((z) => z.querySelector('input')).filter((k) => k.checked && k.dataset.erledigt.split(' ').includes(traeger.value));
        for (const kreuz of abgehakt) kreuz.checked = false;
        zeigen();
    });
    // Nach „Zurück“ setzt der Browser die Kreuze wieder.
    window.addEventListener('pageshow', zeigen);
    zeigen();
}
