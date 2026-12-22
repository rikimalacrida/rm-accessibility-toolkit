# Accessibility Toolkit

Plugin WordPress con un pannello di accessibilità per i visitatori (testo, colori, navigazione, distrazioni) e correzioni automatiche dei problemi più comuni, compatibile con Elementor.

> Un pannello di accessibilità aiuta i visitatori ma da solo non rende un sito conforme a WCAG 2.1 AA, all'European Accessibility Act o alla Legge Stanca: la conformità dipende anche da tema e contenuti.

## Installazione

Scarica `rm-accessibility-toolkit.zip` dall'ultima [release](https://github.com/rikimalacrida/rm-accessibility-toolkit/releases/latest) e caricalo da **Plugin › Aggiungi nuovo › Carica plugin**. Gli aggiornamenti successivi arrivano dalla bacheca di WordPress.

## Uso

- Impostazioni in **Accessibilità** nel menu della bacheca.
- Il pannello si apre dal pulsante flottante, da un link `#accessibilita`, dallo shortcode `[rm_accessibility]` o dal widget Elementor "Pulsante accessibilità".
- Per lasciare il font originale a un elemento (per esempio un'icona particolare), aggiungi la classe CSS `rm-a11y-keep-font` (in Elementor: Avanzate › Classi CSS).

## Nuova versione

1. Aggiorna `Version:` e `RM_A11Y_VERSION` in `rm-accessibility-toolkit.php` e lo `Stable tag` in `readme.txt`.
2. Pubblica su `main`.
3. GitHub Actions vede la versione nuova, esegue i test, costruisce lo zip e crea la release `v0.1.1` con lo zip allegato; i siti la vedono tra gli aggiornamenti.

## Sviluppo

```bash
composer install && npm ci
vendor/bin/phpunit -c phpunit-unit.xml.dist
npm run test:js
```

I test di integrazione e nel browser richiedono un WordPress di prova (vedi `bin/`).
