const NOTE_TO_PC = {
      C:0,'C#':1,Db:1,D:2,'D#':3,Eb:3,E:4,F:5,'F#':6,Gb:6,G:7,'G#':8,Ab:8,A:9,'A#':10,Bb:10,B:11
    };
    const PC_TO_NOTE = ['C','C#','D','Eb','E','F','F#','G','Ab','A','Bb','B'];

    const CHORD_DEFS = {
      maj:  { suffix: '',     iv: [0, 4, 7] },
      m:    { suffix: 'm',    iv: [0, 3, 7] },
      aug:  { suffix: 'aug',  iv: [0, 4, 8] },
      dim:  { suffix: 'dim',  iv: [0, 3, 6] },
      sus2: { suffix: 'sus2', iv: [0, 2, 7] },
      sus4: { suffix: 'sus4', iv: [0, 5, 7] },
      '6':  { suffix: '6',    iv: [0, 4, 7, 9] },
      m6:   { suffix: 'm6',   iv: [0, 3, 7, 9] },
      '7':  { suffix: '7',    iv: [0, 4, 7, 10] },
      maj7: { suffix: 'maj7', iv: [0, 4, 7, 11] },
      m7:   { suffix: 'm7',   iv: [0, 3, 7, 10] },
      m7b5: { suffix: 'm7b5', iv: [0, 3, 6, 10] },
      add9: { suffix: 'add9', iv: [0, 4, 7, 14] },
      '9':  { suffix: '9',    iv: [0, 4, 7, 10, 14] },
      '7#9':{ suffix: '7#9',  iv: [0, 4, 7, 10, 15] },
      '7b9':{ suffix: '7b9',  iv: [0, 4, 7, 10, 13] }
    };

    const ALL_QUALITIES = ['maj', ...Object.keys(CHORD_DEFS).filter(k => k !== 'maj')];

    let lastExportItems = [];
    let lastZipName = 'acordes';
    let activeBlobUrls = [];

    const getChordIntervals = q => (CHORD_DEFS[q] ? CHORD_DEFS[q].iv : CHORD_DEFS.maj.iv);
    const getChordTitle = (root, q) => `${root}${CHORD_DEFS[q] ? CHORD_DEFS[q].suffix : q}`;

    function getInstrumentInitial() {
      const presetEl = document.getElementById('preset');
      const val = presetEl.value;
      if (val === '__piano__') return 'p';

      const text = (presetEl.options[presetEl.selectedIndex]?.textContent || '').trim().toLowerCase();
      if (text.startsWith('guitarra')) return 'g';
      if (text.startsWith('cuatro')) return 'c';
      if (text.startsWith('bajo')) return 'b';
      if (text.startsWith('ukulele')) return 'u';

      const custom = (document.getElementById('tuning').value || '').trim().toLowerCase();
      const ch = custom.replace(/[^a-z]/g, '').charAt(0);
      return ch || 'g';
    }

    function buildChordFilename(acordeUnificado, instrumentInitial, variantTag = '') {
      const base = String(acordeUnificado || 'acorde')
        .replace(/#/g, 's')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '');
      const suffix = variantTag ? `-${variantTag}` : '';
      return `${base}${suffix}_${instrumentInitial}.png`;
    }

    const safeSlug = s => String(s).replace(/#/g, 's').toLowerCase().replace(/[^a-z0-9_-]+/g, '_');

    const noteToMidi = s => {
      const m = s.trim().match(/^([A-Ga-g][#b]?)(-?\d+)$/);
      if (!m) return null;
      const name = m[1][0].toUpperCase() + (m[1][1] || '');
      return (parseInt(m[2], 10) + 1) * 12 + NOTE_TO_PC[name];
    };

    function clearBlobUrls() {
      for (const u of activeBlobUrls) URL.revokeObjectURL(u);
      activeBlobUrls = [];
    }

    function detectBarreAndFingers(frets) {
      const pressed = frets.filter(f => f > 0);
      if (!pressed.length) return { barres: [], fingers: frets.map(() => null) };

      const minF = Math.min(...pressed);
      const atMin = frets.map((f, i) => f === minF ? i : -1).filter(i => i >= 0);

      let barres = [];
      if (atMin.length >= 2) {
        const fromString = atMin[0];
        const toString = atMin[atMin.length - 1];
        const blocked = frets.slice(fromString, toString + 1).some(f => f <= 0);
        if (!blocked) barres.push({ fret: minF, fromString, toString, finger: 1 });
      }

      const fingers = frets.map((f, i) => {
        if (f <= 0) return null;
        if (barres.length && f === minF && i >= barres[0].fromString && i <= barres[0].toString) return 1;
        return Math.min(4, Math.max(barres.length ? 2 : 1, (f - minF) + 1));
      });

      return { barres, fingers };
    }

    function generateStringVoicings(root, quality, tuningNotes, maxFret = 4, limit = 8) {
      const rootPc = NOTE_TO_PC[root];
      const intervals = getChordIntervals(quality);
      const pcs = new Set(intervals.map(i => (rootPc + i) % 12));
      const midis = tuningNotes.map(noteToMidi).filter(x => x !== null);
      const n = midis.length;

      const perString = midis.map(m => {
        const opts = [-1];
        for (let f = 0; f <= maxFret; f++) {
          if (pcs.has((m + f) % 12)) opts.push(f);
        }
        return opts;
      });

      const results = [];
      const cur = new Array(n);

      function score(frets) {
        const pressed = frets.filter(f => f > 0);
        const used = new Set();
        let hasRoot = false, opens = 0, mutes = 0;
        for (let s = 0; s < n; s++) {
          if (frets[s] === -1) { mutes++; continue; }
          if (frets[s] === 0) opens++;
          const pc = (midis[s] + frets[s]) % 12;
          used.add(pc);
          if (pc === rootPc) hasRoot = true;
        }
        if (used.size < Math.min(2, pcs.size)) return null;
        if (!hasRoot) return null;
        if (mutes > Math.floor(n / 2)) return null;

        let coverage = 0;
        for (const pc of pcs) if (used.has(pc)) coverage++;

        const { barres, fingers } = detectBarreAndFingers(frets);
        let pts = coverage * 30 + opens * 8 - mutes * 6;
        if (barres.length) pts += 6;
        if (pressed.length) pts -= Math.max(...pressed) * 1.5;

        return { pts, barres, fingers };
      }

      function dfs(idx) {
        if (results.length > 350) return;
        if (idx === n) {
          const meta = score(cur);
          if (!meta) return;
          results.push({
            score: meta.pts,
            frets: [...cur],
            fingers: meta.fingers,
            barres: meta.barres,
            baseFret: 1,
            fretCount: 4
          });
          return;
        }
        for (const f of perString[idx]) {
          cur[idx] = f;
          dfs(idx + 1);
        }
      }

      dfs(0);

      const seen = new Set();
      return results
        .sort((a, b) => b.score - a.score)
        .filter(v => {
          const k = v.frets.join(',');
          if (seen.has(k)) return false;
          seen.add(k);
          return true;
        })
        .slice(0, limit);
    }

    function generatePianoKeys(root, quality, octaves = 2, inversion = 0) {
      const rootPc = NOTE_TO_PC[root];
      const ivs = getChordIntervals(quality);
      const span = octaves * 12;

      const baseNotes = [];
      for (const iv of ivs) {
        const note = rootPc + iv;
        if (!baseNotes.some(n => (n % 12) === (note % 12))) {
          baseNotes.push(note);
        }
      }

      const maxInv = Math.max(0, Math.min(inversion, baseNotes.length - 1));
      const notes = baseNotes.map((n, idx) => (idx < maxInv ? n + 12 : n));

      const keys = [];
      for (const n of notes) {
        const k = n % span;
        if (!keys.includes(k)) keys.push(k);
      }

      const bassPc = (rootPc + ivs[maxInv % ivs.length]) % 12;
      const bassNote = PC_TO_NOTE[bassPc];
      return { keys, bassNote, inversion: maxInv };
    }

    async function renderCard(payload, filename, container, trackExport = true) {
      const res = await fetch('render.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });

      const ct = (res.headers.get('content-type') || '').toLowerCase();
      if (!res.ok || !ct.includes('image/png')) {
        const txt = await res.text();
        const errBox = document.createElement('div');
        errBox.className = 'err';
        errBox.textContent = `${payload.title || filename}\nHTTP ${res.status}\n${txt.trim()}`;
        container.replaceChildren(errBox);
        return false;
      }

      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      activeBlobUrls.push(url);

      const img = document.createElement('img');
      img.src = url;
      img.alt = payload.title || filename;

      const a = document.createElement('a');
      a.href = url;
      a.download = filename;
      a.className = 'dl';
      a.textContent = `Descargar (${filename})`;

      container.replaceChildren(img, a);

      if (trackExport) {
        lastExportItems.push({ payload, filename });
      }
      return true;
    }

    function syncPresetUI() {
      const preset = document.getElementById('preset').value;
      const mode = document.getElementById('mode').value;
      const tuningInput = document.getElementById('tuning');
      const qualitySelect = document.getElementById('quality');
      const isPiano = preset === '__piano__';

      tuningInput.disabled = isPiano;
      qualitySelect.disabled = mode === 'all';
      document.getElementById('pianoSection').classList.toggle('hidden', !isPiano);
      document.getElementById('stringsSection').classList.toggle('hidden', isPiano);

      if (!isPiano && preset !== 'custom') {
        tuningInput.value = preset;
      }
    }

    document.getElementById('preset').onchange = () => {
      syncPresetUI();
      document.getElementById('go').click();
    };

    document.getElementById('mode').onchange = () => {
      syncPresetUI();
      document.getElementById('go').click();
    };

    document.getElementById('go').onclick = async () => {
      const goBtn = document.getElementById('go');
      const zipBtn = document.getElementById('dlZip');
      const status = document.getElementById('status');

      goBtn.disabled = true;
      zipBtn.disabled = true;
      lastExportItems = [];
      clearBlobUrls();

      const preset = document.getElementById('preset').value;
      const mode = document.getElementById('mode').value;
      const root = document.getElementById('root').value;
      const quality = document.getElementById('quality').value;
      const qualities = mode === 'all' ? ALL_QUALITIES : [quality];
      const inst = getInstrumentInitial();
      lastZipName = `${safeSlug(root)}-${mode}-${inst}`;

      try {
        if (preset === '__piano__') {
          const pianoBox = document.getElementById('piano');
          pianoBox.innerHTML = '';
          document.getElementById('voicings').innerHTML = '';

          if (mode === 'all') {
            pianoBox.className = 'grid';
            pianoBox.style.maxWidth = '';
            document.getElementById('pianoTitle').textContent = `Piano — natural y alteraciones de ${root}`;
            let okCount = 0;

            for (const q of qualities) {
              const title = getChordTitle(root, q);
              const filename = buildChordFilename(title, inst);
              const card = document.createElement('div');
              card.className = 'card';
              pianoBox.appendChild(card);

              status.textContent = `Generando ${title} (${filename})...`;
              const { keys } = generatePianoKeys(root, q, 2, 0);
              const ok = await renderCard({
                type: 'piano',
                title,
                octaves: 2,
                keys
              }, filename, card);
              if (ok) okCount++;
            }
            status.textContent = `Listo: ${okCount} PNG(s) de piano generados.`;
          } else {
            pianoBox.className = 'grid';
            pianoBox.style.maxWidth = '';
            const baseTitle = getChordTitle(root, quality);
            const ivCount = getChordIntervals(quality).length;
            const invCount = Math.min(3, ivCount);
            document.getElementById('pianoTitle').textContent = `Piano — ${baseTitle} (fundamental + inversiones)`;
            let okCount = 0;

            const invTags = ['', 'inv1', 'inv2'];
            for (let inv = 0; inv < invCount; inv++) {
              const { keys, bassNote } = generatePianoKeys(root, quality, 2, inv);
              const title = inv === 0 ? baseTitle : `${baseTitle}/${bassNote}`;
              const filename = buildChordFilename(baseTitle, inst, invTags[inv]);
              const card = document.createElement('div');
              card.className = 'card';
              pianoBox.appendChild(card);

              status.textContent = `Generando ${title} (${filename})...`;
              const ok = await renderCard({
                type: 'piano',
                title,
                octaves: 2,
                keys
              }, filename, card);
              if (ok) okCount++;
            }
            status.textContent = `Listo: ${okCount} inversión(es) de piano generadas.`;
          }
          return;
        }

        document.getElementById('piano').innerHTML = '';
        const tuningNotes = document.getElementById('tuning').value.split(',').map(s => s.trim()).filter(Boolean);
        const grid = document.getElementById('voicings');
        grid.innerHTML = '';

        if (mode === 'all') {
          document.getElementById('stringsTitle').textContent = `Natural + alteraciones de ${root} (1ª–4º traste)`;
          let okCount = 0;

          for (const q of qualities) {
            const title = getChordTitle(root, q);
            const filename = buildChordFilename(title, inst);
            const voicings = generateStringVoicings(root, q, tuningNotes, 4, 1);
            const card = document.createElement('div');
            card.className = 'card';
            grid.appendChild(card);

            if (!voicings.length) {
              card.innerHTML = `<small><strong>${title}</strong><br>Sin postura en 0–4 trastes.</small>`;
              continue;
            }

            const v = voicings[0];
            status.textContent = `Generando ${title} (${filename})...`;
            const ok = await renderCard({
              type: 'strings',
              title,
              tuning: tuningNotes,
              frets: v.frets,
              fingers: v.fingers,
              barres: v.barres,
              baseFret: 1,
              fretCount: 4
            }, filename, card);
            if (ok) okCount++;
          }
          status.textContent = `Listo: ${okCount} PNG(s) generados.`;
          return;
        }

        document.getElementById('stringsTitle').textContent = 'Variaciones de cuerdas (1ª posición + cejilla)';
        const title = getChordTitle(root, quality);
        const voicings = generateStringVoicings(root, quality, tuningNotes, 4, 8);
        let okCount = 0;

        for (let idx = 0; idx < voicings.length; idx++) {
          const v = voicings[idx];
          const filename = buildChordFilename(title, inst, idx === 0 ? '' : `v${idx + 1}`);
          const card = document.createElement('div');
          card.className = 'card';
          grid.appendChild(card);
          const ok = await renderCard({
            type: 'strings',
            title,
            tuning: tuningNotes,
            frets: v.frets,
            fingers: v.fingers,
            barres: v.barres,
            baseFret: 1,
            fretCount: 4
          }, filename, card);
          if (ok) okCount++;
        }
        status.textContent = `Listo: ${okCount} variación(es) generadas.`;
      } finally {
        goBtn.disabled = false;
        zipBtn.disabled = lastExportItems.length === 0;
      }
    };

    document.getElementById('dlZip').onclick = async () => {
      if (!lastExportItems.length) return;
      const btn = document.getElementById('dlZip');
      const status = document.getElementById('status');
      const oldText = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Empaquetando...';

      try {
        const res = await fetch('zip.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ zipName: lastZipName, items: lastExportItems })
        });
        if (!res.ok) {
          status.textContent = `Error ZIP: ${await res.text()}`;
          return;
        }
        const blob = await res.blob();
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `${lastZipName}.zip`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
        status.textContent = `ZIP descargado: ${lastZipName}.zip`;
      } finally {
        btn.disabled = lastExportItems.length === 0;
        btn.textContent = oldText;
      }
    };

    document.getElementById('clearCache').onclick = async () => {
      const btn = document.getElementById('clearCache');
      const status = document.getElementById('status');
      const oldText = btn.textContent;

      btn.disabled = true;
      btn.textContent = 'Limpiando...';

      try {
        const res = await fetch('clear_cache.php', { method: 'POST' });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          status.textContent = 'No se pudo vaciar toda la caché.';
          return;
        }
        status.textContent = `Caché limpia: ${data.deleted} PNG(s) borrados.`;
      } catch (err) {
        status.textContent = `Error al vaciar caché: ${err.message}`;
      } finally {
        btn.disabled = false;
        btn.textContent = oldText;
      }
    };

    syncPresetUI();
    document.getElementById('go').click();