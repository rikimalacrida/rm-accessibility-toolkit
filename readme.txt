=== Accessibility Toolkit ===
Contributors: rm
Tags: accessibilità, accessibility, elementor, wcag
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later

Pannello di accessibilità per i visitatori e correzioni automatiche dei problemi più comuni, compatibile con Elementor.

== Description ==

* Pannello con 14 strumenti: dimensione del testo, spaziatura, interlinea, font leggibile, font per dislessia, contrasto elevato, inversione, scala di grigi, saturazione ridotta, link sottolineati, cursore grande, guida di lettura, blocco delle animazioni, immagini nascoste.
* Si apre dal pulsante flottante, da un link a `#accessibilita`, dallo shortcode `[rm_accessibility]` o dal widget Elementor "Pulsante accessibilità".
* Correzioni automatiche attivabili una per una (link "Salta al contenuto", lingua, etichette, titoli degli iframe, avviso nuova finestra, zoom, tabindex, bordo di focus). Non sovrascrivono mai ciò che la pagina contiene già.
* Nessuna richiesta a domini esterni: i font (Atkinson Hyperlegible e OpenDyslexic, licenza SIL OFL 1.1) sono inclusi e si scaricano solo quando il visitatore attiva lo strumento.

Questo plugin aiuta i visitatori a personalizzare la lettura, ma da solo non rende il sito conforme alle norme di accessibilità (WCAG, European Accessibility Act, Legge Stanca). La conformità dipende anche da tema e contenuti.

== Privacy ==

Le scelte del visitatore restano nel suo browser, in `localStorage` alla chiave `rm_a11y`. Non si usano cookie e nulla viene inviato al server, quindi non serve il consenso.

== Uninstall ==

Le impostazioni vengono eliminate solo se nella scheda Pannello è attiva l'opzione "Elimina le impostazioni quando il plugin viene eliminato".
Le scelte salvate dai visitatori nel loro browser (`localStorage`) non si possono cancellare dal sito: restano sui loro dispositivi finché non svuotano i dati del browser. Non contengono dati personali.

== Changelog ==

= 0.1.1 =
* Prova del sistema di aggiornamento da GitHub; nessuna modifica di funzionamento.

= 0.1.0 =
* Prima versione.
