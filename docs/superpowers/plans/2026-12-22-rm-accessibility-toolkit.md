# rm-accessibility-toolkit — Piano di implementazione

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Plugin WordPress "Accessibility Toolkit" con un pannello di strumenti per il visitatore (testo, colori, navigazione, distrazioni), correzioni automatiche dei problemi più comuni, integrazione con Elementor e aggiornamenti da GitHub.

**Architecture:** PHP leggero: impostazioni, markup del pannello, configurazione e admin. Tutti gli effetti e le correzioni avvengono nel browser, in vanilla JS (`assets/js/a11y.js` per pannello ed effetti, `assets/js/fixes.js` per le correzioni) con CSS a classi sull'elemento `<html>`. Le scelte del visitatore stanno in `localStorage`. Le parti comuni (aggiornamenti, contesto, helper dei campi admin, ambiente di test, CI, build) si copiano da `rm-cookie-consent`, cambiando il prefisso.

**Tech Stack:** come `rm-cookie-consent`. In più ci sono i font Atkinson Hyperlegible e OpenDyslexic (licenza SIL OFL 1.1), inclusi in woff2.

**Spec:** `docs/2026-12-21-plugin-cookie-accessibilita-design.md` (sezioni 3, 5, 7, 8). Bozze grafiche: https://claude.ai/artifact/5YsMeYwcRA1b1io7Sg8FVT (tavola "Pannello accessibilità").

**Prerequisito:** il piano `2026-12-22-rm-cookie-consent.md` è completato almeno fino al Task 12, perché qui se ne copiano le parti comuni.

## Global Constraints

- Slug e text domain `rm-accessibility-toolkit`; namespace PHP `RM\A11yToolkit`; prefisso funzioni, opzioni e hook `rm_a11y_`; prefisso CSS `rm-a11y-`; oggetto JS `window.rmA11y`.
- Nome visibile: "Accessibility Toolkit". Intestazione con `Update URI: https://github.com/{GITHUB_OWNER}/rm-accessibility-toolkit`, dove `{GITHUB_OWNER}` è lo stesso account del piano cookie. `Requires at least: 6.4`, `Requires PHP: 7.4`.
- Strumenti, con queste chiavi e in quest'ordine: `text_size`, `spacing`, `line_height`, `readable_font`, `dyslexia_font`, `contrast`, `invert`, `grayscale`, `saturation`, `underline_links`, `big_cursor`, `reading_guide`, `stop_animations`, `hide_images`.
- Dimensione del testo: da 100 a 150, a passi di 10.
- Spaziatura secondo i valori di WCAG 1.4.12: `letter-spacing: .12em`, `word-spacing: .16em`; l'interlinea diventa `1.8`.
- Apertura del pannello: link `#accessibilita`, classe `rm-open-a11y`, pulsante flottante (attivo di default).
- Chiave di `localStorage`: `rm_a11y`, con valore `{v:1, size:number, on:{[tool]:true}}`. Nessun cookie.
- Testi predefiniti (traduzione it_IT): titolo "Accessibilità", "Ripristina", "Dichiarazione di accessibilità", etichetta del pulsante "Strumenti di accessibilità", link "Salta al contenuto", avviso " (si apre in una nuova finestra)"; etichette degli strumenti come nelle bozze ("Dimensione del testo", "Spaziatura del testo", "Interlinea", "Font leggibile", "Font per dislessia", "Contrasto elevato", "Inverti i colori", "Scala di grigi", "Riduci la saturazione", "Sottolinea i link", "Cursore grande", "Guida di lettura", "Ferma le animazioni", "Nascondi le immagini").
- Nessun testo per il visitatore dice che il sito è "accessibile" o "conforme". L'admin mostra sempre l'avvertenza della spec 7.3.
- Pannello e correzioni sono inattivi in admin, REST, AJAX, feed, nell'editor e nell'anteprima di Elementor.
- Il pannello stesso deve rispettare WCAG 2.2 AA, verificato con axe.
- Peso: `a11y.js` + `fixes.js` + `a11y.css` minificati e compressi con gzip stanno sotto 15 KB. I font non rientrano nel conteggio e si caricano solo quando lo strumento relativo viene attivato.
- Nessuna richiesta verso domini esterni.

## Review Focus

1. **Font a icone** (Font Awesome, eicons di Elementor, Phosphor, dashicons): con "Font leggibile" o "Font per dislessia" le icone devono restare icone. Gli elementi con classi che contengono `icon`, `eicon`, `fa-`, `ph-` o `dashicons`, gli `i` vuoti e gli pseudo-elementi `::before`/`::after` che usano font a icone mantengono il proprio font. → test nel Task 3.
2. **Intestazioni fisse e sezioni "sticky" di Elementor con i filtri colore attivi** (inversione, scala di grigi, saturazione): restano fisse. Il filtro si applica a `html`, non a un contenitore, e con l'inversione il pannello resta leggibile. → test E2E nel Task 3.
3. **Ingrandimento del testo ripetuto e contenuti aggiunti dopo il caricamento** (popup di Elementor, slider, "carica altri"): passando da 130 a 150 e poi a 100 si torna esattamente alle dimensioni originali, senza ingrandimenti cumulati; anche i nuovi contenuti vengono ingranditi. → test nel Task 3.
4. **`localStorage` non disponibile o corrotto** (navigazione privata che lancia eccezioni, JSON non valido): il pannello funziona per la sessione corrente, senza errori. → test nel Task 2.
5. **Pagine già curate:** le correzioni non duplicano un link "salta al contenuto" esistente, non sovrascrivono `lang`, `aria-label`, `title` o `<label>` già presenti e non aggiungono due volte l'avviso della nuova finestra. → test nel Task 4.

---

## Struttura dei file

```
rm-accessibility-toolkit/
  rm-accessibility-toolkit.php  uninstall.php
  composer.json package.json phpcs.xml.dist phpunit-*.xml.dist .distignore .gitignore docker-compose.yml bin/
  .github/workflows/ci.yml release.yml   wpml-config.xml
  includes/
    Plugin.php  Settings.php  Context.php  Frontend.php  Shortcodes.php  Updater.php
    Elementor/Integration.php  Elementor/A11yButtonWidget.php
    Admin/Admin.php  Admin/Fields.php  Admin/SettingsPage.php
  assets/js/a11y.js  assets/js/fixes.js  assets/css/a11y.css
  assets/fonts/AtkinsonHyperlegible-{Regular,Bold}.woff2  OpenDyslexic-{Regular,Bold}.woff2  OFL-*.txt
  assets/admin/admin.css admin.js
  languages/…
  tests/php/{unit,integration}/…  tests/js/…  tests/e2e/…
```

---

### Task 0: Repository e scheletro da parti comuni

**Files:**
- Create: la struttura di radice, `includes/Plugin.php`; copiati e rinominati da `rm-cookie-consent`: `includes/Context.php`, `includes/Updater.php`, `includes/Admin/Fields.php`, `docker-compose.yml`, `bin/test-env.sh`, `bin/build-zip.sh`, `phpcs.xml.dist`, `phpunit-*.xml.dist`, `.github/workflows/*`, `.distignore`
- Test: `tests/php/unit/SmokeTest.php`, `tests/php/integration/ActivationTest.php`, `tests/js/smoke.test.js`

**Interfaces:**
- Produces:
  - Costanti `RM_A11Y_VERSION` (`'0.1.0'`), `RM_A11Y_FILE`, `RM_A11Y_DIR`, `RM_A11Y_URL`, `RM_A11Y_REPO_URL`.
  - `Plugin::instance()`, `Plugin::boot()` (emette `rm_a11y_booted`), `Context::is_public_page()` e `Context::is_elementor_editing()` con la stessa semantica del piano cookie.
  - Gli stessi script composer e npm.
  - Ambiente Docker sulla porta **8890**, con il database dei test sulla **3308**, per poter girare insieme a quello del plugin cookie.

- [ ] **Step 1: Repository.** Chiama `offer_new_repository` con nome `rm-accessibility-toolkit` e fai creare il repository pubblico. Clonalo in `/home/user/rm-accessibility-toolkit`.
- [ ] **Step 2: Test di fumo** (come nel Task 0 del piano cookie, con nomi e costanti `rm_a11y`).
- [ ] **Step 3: Esegui i test e verificane il fallimento.** Comando: `composer test:unit`. Atteso: FAIL.
- [ ] **Step 4: Copia le parti comuni.** Cambia namespace, prefissi, slug, porte e pattern dello zip in `Updater` (`/rm-accessibility-toolkit\.zip$/`). Nessun'altra modifica, così le parti comuni restano confrontabili tra i due repository.
- [ ] **Step 5: Esegui tutte le suite e verificane il successo.** Comandi: `bin/test-env.sh up && composer test:unit && composer test:integration && npm run test:js && composer lint`. Atteso: PASS.
- [ ] **Step 6: Commit e push.** Messaggio: `chore: scaffold plugin from shared parts`.

---

### Task 1: Impostazioni e output per il visitatore

**Files:**
- Create: `includes/Settings.php`, `includes/Frontend.php`
- Test: `tests/php/integration/SettingsTest.php`, `tests/php/integration/FrontendTest.php`

**Interfaces:**
- Produces:
  - `Settings::OPTION = 'rm_a11y_settings'`; `Settings::TOOLS`, cioè le 14 chiavi della Global Constraints; `Settings::defaults()`, `all()`, `get(string $dotted)` e `sanitize(array $input, array $current)`, come nel piano cookie.
  - Schema:
    - `tools`: elenco delle chiavi attive, predefinito tutte.
    - `launcher`: `{enabled:true, position:'bottom-left' (oppure 'bottom-right', 'middle-left', 'middle-right'), size:48 (40–64), offset:16 (0–64)}`.
    - `remember`: true. `statement_url`: '' (`esc_url_raw`).
    - `fixes`: `{skip_link:true, skip_target:'main, #main, #content, [role="main"]', lang:true, icon_labels:true, iframe_titles:true, form_labels:true, new_window:true, viewport_zoom:true, positive_tabindex:true, focus_outline:false}`.
    - `design`: `{primary:'#1F4E79', on_primary:'#FFFFFF', background:'#FFFFFF', text:'#1B2430', radius:8, z_index:99991, font_family:'inherit', use_elementor_globals:false}`.
    - `texts`: `{title, reset, statement, launcher_label, skip_link, new_window}`.
    - `delete_data_on_uninstall`: false.
  - `Frontend`: solo se `Context::is_public_page()`.
    - Su `wp_head` con priorità 2 stampa `<script id="rm-a11y-config">window.rmA11yConfig = {tools, remember, lang: get_bloginfo('language'), fixes, texts:{…, labels:{[tool]:etichetta}}, fontsUrl: RM_A11Y_URL.'assets/fonts/'}</script>` e `<style id="rm-a11y-tokens">` con le variabili `--rm-a11y-*`.
    - Accoda `a11y.css`, `a11y.js` e `fixes.js` con `defer`.
    - Su `wp_footer` (priorità 5) stampa `<div id="rm-a11y" class="rm-a11y rm-a11y--{position}" data-rm-ignore>`, che contiene:
      - il pulsante `.rm-a11y-launcher`, con `aria-expanded="false"` e `aria-controls="rm-a11y-panel"`, solo se il launcher è abilitato;
      - `<section id="rm-a11y-panel" role="dialog" aria-modal="true" aria-labelledby="rm-a11y-title" hidden>`, con intestazione, gruppo dimensione testo (pulsanti − e + con `aria-label` e un `<output aria-live="polite">`), una griglia di `button[aria-pressed][data-rm-tool]` per gli strumenti attivi, piè di pagina con Ripristina e link alla dichiarazione (se impostata) e una regione `<div class="rm-a11y-sr" aria-live="polite">`.
    - Markup e testi seguono la bozza.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `SettingsTest`: `test_defaults`, `test_unknown_tool_dropped`, `test_size_and_offset_clamped`, `test_statement_url_sanitized`, `test_skip_target_selector_sanitized` (via i tag HTML e `{}`).
  - `FrontendTest`: `test_panel_markup_lists_only_enabled_tools_in_order`, `test_launcher_absent_when_disabled`, `test_statement_link_only_when_set`, `test_nothing_in_elementor_preview`, `test_config_contains_lang_and_labels`, `test_tokens_use_elementor_globals_when_enabled`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comando: `composer test:integration -- --filter 'SettingsTest|FrontendTest'`. Atteso: FAIL.
- [ ] **Step 3: Implementa.**
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: settings and panel markup`.

---

### Task 2: Funzionamento del pannello

**Files:**
- Create: `assets/js/a11y.js` (parte pannello e stato)
- Test: `tests/js/panel.test.js` (jsdom, fixture `tests/js/fixtures/page.html` con il markup del Task 1)

**Interfaces:**
- Consumes: `window.rmA11yConfig` e il markup del Task 1.
- Produces:
  - `window.rmA11y`:
    - `open(): void`, `close(): void`;
    - `toggle(tool: string, on?: boolean): void`;
    - `setSize(n: number): void`;
    - `reset(): void`;
    - `state(): {size, on}`.
  - Classe `rm-a11y-{tool}` sull'elemento `<html>` per ogni strumento attivo. Variabile `--rm-a11y-scale` su `<html>`. Classe `rm-a11y-text-scaled` quando la dimensione è diversa da 100.
  - Evento `rm:a11y` su `document`, con `detail = {tool, on, state}`.
  - Gli effetti dei singoli strumenti sono applicati dal Task 3 tramite un registro `rmA11y._effects[tool] = {on(), off()}`.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `launcher toggles panel and aria-expanded`.
  - `hash #accessibilita and .rm-open-a11y open panel`.
  - `Escape closes and returns focus to opener`; `focus trapped inside panel`.
  - `tool button toggles aria-pressed and html class`.
  - `size buttons step 10 within 100-150 and output announces value`.
  - `state persisted to localStorage and restored on load before first paint`: la classe è già presente quando scatta `DOMContentLoaded`.
  - `remember false: nothing written`.
  - `localStorage throwing or corrupted: works in memory without errors`. *(Review Focus 4)*
  - `reset clears all and storage`.
  - `live region announces "Contrasto elevato attivato"`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comando: `npm run test:js -- tests/js/panel.test.js`. Atteso: FAIL.
- [ ] **Step 3: Implementa.** Le classi salvate si ripristinano il prima possibile: uno snippet inline di poche righe, stampato da `Frontend` dopo la configurazione in `wp_head`, legge `rm_a11y` e applica subito le classi su `<html>`, per evitare il lampo di contenuto non modificato. Aggiungi questo snippet anche al Task 1, con il test `test_early_restore_snippet_printed`.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: panel behaviour, state and keyboard support`.

---

### Task 3: Effetti degli strumenti

**Files:**
- Create: `assets/css/a11y.css`, i font in `assets/fonts/` con le licenze OFL
- Modify: `assets/js/a11y.js` (effetti che richiedono JS)
- Test: `tests/js/effects.test.js`, `tests/e2e/effects.spec.js`, `tests/e2e/fixtures/elementor-like.html`, `tests/js/budget.test.js`

**Interfaces:**
- Consumes: il registro `_effects` e le classi del Task 2.
- Produces (decisione del progettista sul metodo di ingrandimento, spec 7.1):
  - **Dimensione del testo:** quando la scala è diversa da 1, JS scorre gli elementi del `body`, escluso `#rm-a11y`, e salta `script`, `style`, `svg`, `noscript` e `iframe`. Per ogni elemento con testo proprio (nodi di testo diretti non vuoti) o che sia un campo di form, legge **una volta** la dimensione calcolata originale e la salva in una `WeakMap`, insieme all'eventuale `font-size` inline originale. Poi imposta `style.setProperty('font-size', round2(orig * scale) + 'px', 'important')`. L'elaborazione avviene a blocchi di al massimo 8 ms con `requestAnimationFrame`. Un `MutationObserver` (con debounce di 200 ms) gestisce i nodi aggiunti. Con scala 1 ripristina i valori inline originali e scollega l'observer.
  - **Filtri colore:** JS calcola un'unica stringa `filter` da `grayscale(1)`, `saturate(.35)` e `invert(1) hue-rotate(180deg)` e la mette in `--rm-a11y-filter` su `<html>`; il CSS applica `html{filter:var(--rm-a11y-filter)}`. Con l'inversione `#rm-a11y`, `img`, `video` e `picture` ricevono il contro-filtro `invert(1) hue-rotate(180deg)`.
  - **Contrasto elevato:** sfondi neri, testo bianco, link gialli (`#FFE14D`), bordi bianchi su tutti gli elementi fuori da `#rm-a11y`, con le immagini intatte.
  - **Font:** `@font-face` con `font-display: swap`. Il font viene caricato solo all'attivazione: le regole `@font-face` stanno sotto `html.rm-a11y-readable_font` e `html.rm-a11y-dyslexia_font`. I font a icone sono esclusi come da Review Focus 1.
  - **Cursore grande:** un SVG di 48 px inline in `cursor:url(data:…) 4 4, auto`, anche su link e pulsanti.
  - **Guida di lettura:** una fascia fissa alta 40 px che segue il puntatore (con `pointermove` e rAF), nascosta sui dispositivi touch (`pointer: coarse`) e con `aria-hidden`.
  - **Ferma le animazioni:** CSS che azzera `animation`, `transition` e `scroll-behavior`. JS mette in pausa ogni `video` (anche i video di sfondo di Elementor) e congela le GIF della stessa origine disegnando il primo frame su `<canvas>`; con lo spegnimento ripristina tutto.
  - **Nascondi immagini:** `visibility:hidden` su `img`, `picture`, `video` e `svg[role="img"]` fuori dal pannello, più `background-image:none !important`.
  - **Sottolinea i link:** `text-decoration: underline !important` sui link fuori dal pannello.
  - Il pannello ha dimensioni in px fissate e regole con `!important`, così nessun effetto lo altera (tranne il contro-filtro).

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `effects.test.js` (jsdom con stili calcolati simulati):
    - `text scaling sets px from original computed size`: `32px` a 130% dà `41.6px`;
    - `nested em child not double scaled`;
    - `130 -> 150 -> 100 returns exact original including inline styles`;
    - `added nodes after load get scaled`; *(Review Focus 3)*
    - `filter string combines tools`;
    - `icon elements keep font-family with readable font`, con `<i class="fa fa-user">` e `<span class="eicon-close">`. *(Review Focus 1)*
  - `effects.spec.js` (Playwright su `elementor-like.html` servito dal WordPress di test come pagina, con intestazione `position:sticky` e `position:fixed`, titoli in px, icone di Font Awesome e una GIF):
    - `each tool changes the page and off restores pixels` (confronto di screenshot con tolleranza);
    - `sticky header stays fixed with invert and grayscale`; *(Review Focus 2)*
    - `panel readable with invert` (contrasto del testo del pannello misurato ≥ 4.5:1);
    - `fonts requested only after enabling tool`;
    - `no requests to other domains`;
    - `panel and launcher have no transitions under prefers-reduced-motion`.
  - `budget.test.js`: la somma gzip di `a11y.js`, `fixes.js` e `a11y.css` minificati sta sotto 15360 byte.
- [ ] **Step 2: Procurati i font.**
  - Atkinson Hyperlegible dal repository GitHub ufficiale `googlefonts/atkinson-hyperlegible`; OpenDyslexic dal repository GitHub `antijingoist/opendyslexic`.
  - Se manca il formato woff2, converti da TTF con `npx ttf2woff2`.
  - Includi i file di licenza OFL.
- [ ] **Step 3: Esegui i test e verificane il fallimento.** Comandi: `npm run test:js -- tests/js/effects.test.js tests/js/budget.test.js` e `npm run test:e2e -- tests/e2e/effects.spec.js`. Atteso: FAIL.
- [ ] **Step 4: Implementa.**
- [ ] **Step 5: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 6: Commit.** Messaggio: `feat: tool effects (text, colours, fonts, navigation, distractions)`.

---

### Task 4: Correzioni automatiche

**Files:**
- Create: `assets/js/fixes.js`
- Test: `tests/js/fixes.test.js`

**Interfaces:**
- Consumes: `rmA11yConfig.fixes`, `rmA11yConfig.lang`, `rmA11yConfig.texts`.
- Produces:
  - `window.rmA11yFixes.run(root: ParentNode = document): void`, che applica le correzioni attive. Va eseguito su `DOMContentLoaded` e poi sui sottoalberi aggiunti, con un `MutationObserver` e debounce di 500 ms.
  - Regole:
    - **skip_link:** se il primo elemento focalizzabile non è già un link interno (`href^="#"`) il cui testo contiene "salta" o "skip", inserisce come primo figlio del body `<a class="rm-a11y-skip" href="#…">` con il testo `texts.skip_link`, visibile solo al focus. La destinazione è il primo elemento che corrisponde a `skip_target`; se non ha `id` riceve `rm-a11y-main`, più `tabindex="-1"` se non è focalizzabile. Se nessuna destinazione esiste, non fa nulla.
    - **lang:** imposta `lang` su `<html>` solo se assente o vuoto.
    - **icon_labels:** per `a` e `button` senza nome accessibile (nessun testo visibile o nascosto, nessun `aria-label` o `aria-labelledby`, nessun `img[alt]` non vuoto), usa nell'ordine: `title`, il `<title>` di un SVG interno, le classi social di Elementor (`elementor-social-icon-{rete}`, da cui "Facebook", "Instagram", "LinkedIn", "YouTube", "X", "TikTok", "WhatsApp"). Altrimenti lascia l'elemento com'è.
    - **iframe_titles:** un iframe senza `title` riceve "Contenuto incorporato da {host}".
    - **form_labels:** `input` (esclusi `hidden`, `submit`, `button`, `reset`, `image`), `select` e `textarea` senza etichetta ricevono `aria-label` dal `placeholder`, altrimenti dal `name` reso leggibile (`first_name` diventa "First name").
    - **new_window:** ai link con `target="_blank"` senza l'avviso viene aggiunto `<span class="rm-a11y-sr-only">{texts.new_window}</span>`; `rel` si integra con `noopener`.
    - **viewport_zoom:** dal meta viewport si tolgono `maximum-scale` e `user-scalable=no` (o `=0`).
    - **positive_tabindex:** `tabindex` maggiore di 0 diventa 0.
    - **focus_outline:** classe `rm-a11y-focus-outline` su `<html>`. Il CSS fornisce `:focus-visible{outline:3px solid var(--rm-a11y-primary); outline-offset:2px}`.
  - Nessuna correzione tocca `#rm-a11y`, `#rm-cc` o gli elementi con `data-rm-ignore`.

- [ ] **Step 1: Scrivi i test che falliscono.** Per ogni regola un test positivo e uno di non duplicazione o non sovrascrittura *(Review Focus 5)*:
  - `existing skip link kept`; `aria-label kept`; `existing title kept`; `label[for] respected`; `wrapping label respected`; `notice added once on rerun`; `lang kept`;
  - `no target → no skip link`;
  - `social icon class yields name`;
  - `fixes run on added subtree`;
  - `disabled fix does nothing`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Comando: `npm run test:js -- tests/js/fixes.test.js`. Atteso: FAIL.
- [ ] **Step 3: Implementa.** Il nome accessibile si calcola con una funzione semplificata `accessibleName(el): string`, che considera testo, `aria-label`, `aria-labelledby`, `alt` e `title` (e non implementa tutto l'algoritmo accname).
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: automatic accessibility fixes`.

---

### Task 5: Amministrazione, shortcode ed Elementor

**Files:**
- Create: `includes/Admin/Admin.php`, `includes/Admin/SettingsPage.php`, `assets/admin/*`, `includes/Shortcodes.php`, `includes/Elementor/Integration.php`, `includes/Elementor/A11yButtonWidget.php`
- Test: `tests/php/integration/AdminTest.php`, `tests/php/integration/ShortcodesTest.php`, `tests/e2e/admin-elementor.spec.js`

**Interfaces:**
- Consumes: `Settings`, `Admin/Fields` (copiato), `Context`.
- Produces:
  - Menu "Accessibility Toolkit" (slug `rm-a11y`, capability `manage_options`, icona `dashicons-universal-access-alt`). Schede:
    - `panel`: pulsante flottante, strumenti (caselle nell'ordine fisso), memorizzazione, dichiarazione;
    - `fixes`;
    - `design`;
    - `texts`;
    - `tools`: esporta e importa JSON.
  - In testa a ogni scheda c'è l'avvertenza fissa (testo it_IT): "Questo plugin aiuta i visitatori a personalizzare la lettura, ma da solo non rende il sito conforme alle norme di accessibilità (WCAG, European Accessibility Act, Legge Stanca). La conformità dipende anche da tema e contenuti."
  - Shortcode `[rm_accessibility text="Accessibilità" class=""]`, che stampa `<a href="#accessibilita" class="rm-open-a11y {class}">`.
  - Widget Elementor `rm-a11y-button` ("Pulsante accessibilità"), con i controlli testo, icona facoltativa (`Controls_Manager::ICONS`), tipografia, colori normale e hover, padding e bordo. Stampa lo stesso markup dello shortcode e, se c'è l'icona, la marca `aria-hidden`.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `AdminTest`: `test_menu_requires_manage_options`, `test_warning_present_on_every_tab`, `test_import_invalid_json_keeps_settings`, `test_export_roundtrip`.
  - `ShortcodesTest`: `test_markup`.
  - `admin-elementor.spec.js`: `disable a tool hides it in panel`, `move launcher to bottom-right`, `widget opens panel on front`, `editor loads without panel and without console errors`.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Atteso: FAIL. Per Elementor e Elementor Pro nell'ambiente Docker valgono le stesse istruzioni del Task 11 del piano cookie. Il permesso per `downloads.wordpress.org` è già stato concesso.
- [ ] **Step 3: Implementa.**
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: admin pages, shortcode and Elementor widget`.

---

### Task 6: Traduzioni, WPML/Polylang, disinstallazione, aggiornamenti e release

**Files:**
- Create: `languages/*`, `wpml-config.xml`, `uninstall.php`
- Modify: `includes/Plugin.php`, `bin/build-zip.sh` (aggiunge `assets/fonts`), `.distignore`
- Test: `tests/php/integration/I18nTest.php`, `tests/php/integration/UninstallTest.php`, `tests/php/integration/UpdaterTest.php`, `tests/js/zip.test.js`

**Interfaces:**
- Produce gli stessi elementi del Task 12 del piano cookie, con il prefisso `rm_a11y`. In più, lo zip contiene `assets/fonts/*.woff2` e le licenze OFL.

- [ ] **Step 1: Scrivi i test che falliscono.**
  - `I18nTest`: in it_IT i testi predefiniti e le etichette degli strumenti corrispondono alla Global Constraints.
  - `UninstallTest`: con l'opzione disattivata i dati restano; con l'opzione attiva si cancellano.
  - `UpdaterTest`: filtro `puc_request_info_result-rm-accessibility-toolkit` registrato.
  - `zip.test.js`: contenuti inclusi ed esclusi come nel piano cookie, più i font.
- [ ] **Step 2: Esegui i test e verificane il fallimento.** Atteso: FAIL.
- [ ] **Step 3: Implementa.** Pulizia di `localStorage`: non è possibile da PHP; documentalo nel readme.
- [ ] **Step 4: Esegui i test e verificane il successo.** Atteso: PASS.
- [ ] **Step 5: Commit.** Messaggio: `feat: translations, multilingual, uninstall, updater and release build`.

---

### Task 7: Test end-to-end, axe e prima release

**Files:**
- Create: `tests/e2e/a11y-flows.spec.js`

- [ ] **Step 1: Scrivi i test E2E**, eseguiti su una pagina Elementor con Hello Elementor:
  - `keyboard only: open via launcher, toggle every tool, reset, close with Escape`;
  - `choices persist across pages`;
  - `#accessibilita footer link opens panel`;
  - `axe: no violations in open panel (wcag2a, wcag2aa, wcag22aa)`;
  - `axe before/after fixes: violations for image-alt-less icon links, frame-title and label decrease`;
  - `works alongside rm-cookie-consent`: entrambi i plugin attivi, banner e pulsante flottante nello stesso angolo senza sovrapporsi (il pulsante si sposta sopra il banner finché questo è visibile, tramite l'evento `rm:consent` e la classe `rm-cc-open` su `<html>`).
- [ ] **Step 2: Coordina la convivenza con il banner.**
  - L'ultimo test richiede un piccolo contratto tra i due plugin. `rm-cookie-consent` aggiunge la classe `rm-cc-open` su `<html>` mentre il banner è visibile e la toglie alla chiusura: aggiungi questa riga e il suo test nel repository cookie, in `consent.js`, come patch 0.1.x.
  - `a11y.css` sposta `.rm-a11y-launcher` con `html.rm-cc-open .rm-a11y--bottom-left .rm-a11y-launcher{bottom:calc(var(--rm-a11y-offset) + var(--rm-cc-banner-h, 0px))}`.
  - Il plugin cookie espone `--rm-cc-banner-h` su `<html>`, misurato con `ResizeObserver`.
- [ ] **Step 3: Esegui le suite.** Comandi: `npm run test:e2e && composer lint && composer test:unit && composer test:integration && npm run test:js`. Atteso: PASS.
- [ ] **Step 4: Release 0.1.0.** Tag `v0.1.0`, poi verifica dello zip nella release, installazione in un WordPress pulito e prova di aggiornamento con `v0.1.1`, come nel piano cookie.
- [ ] **Step 5: Commit e consegna.** Messaggio: `test: end-to-end accessibility flows`. Invia lo zip e il link della release al committente.
