// Rückfrage vor dem Löschen
document.addEventListener('submit', (e) => {
    const frage = e.target.dataset.bestaetigen;
    if (frage && !confirm(frage)) e.preventDefault();
});

// Listen filtern
for (const feld of document.querySelectorAll('[data-filter]')) {
    const zeilen = [...document.querySelector(feld.dataset.filter).children];
    feld.addEventListener('input', () => {
        const suche = feld.value.trim().toLowerCase();
        for (const zeile of zeilen) zeile.hidden = !zeile.textContent.toLowerCase().includes(suche);
    });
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
            const antwort = await fetch(`${knopf.dataset.dateiauswahl}?ordner=${encodeURIComponent(teile.join('/'))}`, { headers: { Accept: 'application/json' } });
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
empfaenger?.addEventListener('change', () => {
    const treffer = [...empfaenger.list.options].find((o) => o.value.toLowerCase() === empfaenger.value.trim().toLowerCase());
    for (const name of ['kontoinhaber', 'kontonummer']) {
        const feld = empfaenger.form.querySelector(`[name$="[${name}]"]`);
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
    const zeigen = () => {
        const text = suche.value.trim().toLowerCase();
        let anzahl = 0, cent = 0, sichtbar = 0;
        for (const zeile of zeilen) {
            const kreuz = zeile.querySelector('input');
            const erledigt = traeger.value !== '' && kreuz.dataset.erledigt.split(' ').includes(traeger.value);
            zeile.querySelector('em').hidden = !erledigt;
            zeile.hidden = !kreuz.checked && ((erledigt && !alle.checked) || !zeile.textContent.toLowerCase().includes(text));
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
    zeigen();
}
