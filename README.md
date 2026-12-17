# Biblioteca SanMamante

Biblioteca digitale della Comunità ortodossa di San Mamante, Pistoia.

## Stato

Prima anteprima, non definitiva: incipit delle Catechesi battesimali di san Giovanni Crisostomo. Il testo greco e la traduzione richiedono revisione filologica ed editoriale. La pagina è impostata come noindex.

## Struttura

- `site/index.html`: pagina statica della biblioteca.
- `deployment/sincronizza-biblioteca.php`: script di installazione sul server Aruba, eseguito da cron PHP.

## Pubblicazione

Destinazione prevista: https://www.sanmamante.org/biblioteca/.

Installare lo script nella cartella `/biblioteca/` e programmare un cron PHP ogni 30 minuti. Il cron scarica soltanto `site/index.html` dal ramo `main` via HTTPS e sostituisce atomicamente il corrispondente file locale se è cambiato. Non scarica né esegue script dal repository. In caso di errore mantiene la pagina precedente. Il sincronizzatore non è invocabile via HTTP.

Non inserire mai password, token o credenziali nel repository pubblico. Ogni modifica al ramo `main` di `site/index.html` sarà pubblicata automaticamente quando il cron sarà attivo. Il cron e il primo aggiornamento devono ancora essere configurati e verificati su Aruba.
