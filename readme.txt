=== Accessibility Toolkit ===
Contributors: rm
Tags: accessibilità, accessibility, elementor, wcag
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.1
License: GPLv2 or later

Pannello di accessibilità per i visitatori e correzioni automatiche dei problemi più comuni, compatibile con Elementor.

== Description ==

* Pannello con 14 strumenti: dimensione del testo, spaziatura, interlinea, font leggibile, font per dislessia, contrasto elevato, inversione, scala di grigi, saturazione ridotta, link sottolineati, cursore grande, guida di lettura, blocco delle animazioni, immagini nascoste.
* Si apre dal pulsante flottante, da un link a `#accessibilita`, dallo shortcode `[rm_accessibility]` o dal widget Elementor "Pulsante accessibilità".
* Correzioni automatiche attivabili una per una (link "Salta al contenuto", lingua, etichette, titoli degli iframe, avviso nuova finestra, zoom, tabindex, bordo di focus). Non sovrascrivono mai ciò che la pagina contiene già.
* Dichiarazione di accessibilità (Accessibility Toolkit › Dichiarazione): controllo automatico delle pagine scelte con axe-core (WCAG 2.1 AA), verifiche manuali da spuntare, dati del titolare e bozza di pagina sul modello AgID, collegata al pannello quando viene pubblicata. Il controllo automatico trova solo una parte dei problemi: la dichiarazione va rivista prima di pubblicarla.
* Nessuna richiesta a domini esterni: i font (Atkinson Hyperlegible e OpenDyslexic, licenza SIL OFL 1.1) sono inclusi e si scaricano solo quando il visitatore attiva lo strumento.

Questo plugin aiuta i visitatori a personalizzare la lettura, ma da solo non rende il sito conforme alle norme di accessibilità (WCAG, European Accessibility Act, Legge Stanca). La conformità dipende anche da tema e contenuti.

== Privacy ==

Le scelte del visitatore restano nel suo browser, in `localStorage` alla chiave `rm_a11y`. Non si usano cookie e nulla viene inviato al server, quindi non serve il consenso.

== Uninstall ==

Le impostazioni vengono eliminate solo se nella scheda Pannello è attiva l'opzione "Elimina le impostazioni quando il plugin viene eliminato".
Le scelte salvate dai visitatori nel loro browser (`localStorage`) non si possono cancellare dal sito: restano sui loro dispositivi finché non svuotano i dati del browser. Non contengono dati personali.

== Credits ==

Il controllo automatico usa axe-core 4.14.1 di Deque Systems (licenza MPL-2.0, codice sorgente: https://github.com/dequelabs/axe-core), incluso senza modifiche in `assets/axe-core` con la sua licenza (`LICENSE`) e le licenze dei componenti di terze parti che contiene (`LICENSE-3RD-PARTY.txt`).

== Changelog ==

= 0.2.1 =
* Con Cookie Consent 0.2.2 o successivo: se il pulsante cookie sta nello stesso angolo, il pulsante accessibilità e il pannello si mettono sopra invece di sovrapporsi.

= 0.2.0 =
* Nuovo: schermata Dichiarazione, con controllo automatico delle pagine (axe-core), verifiche manuali, dati della dichiarazione e creazione della pagina in bozza sul modello AgID, nella lingua del sito.
* Il pannello collega la pagina della dichiarazione quando è pubblicata; un indirizzo inserito nella scheda Pannello ha la precedenza.

= 0.1.1 =
* Prova del sistema di aggiornamento da GitHub; nessuna modifica di funzionamento.

= 0.1.0 =
* Prima versione.
