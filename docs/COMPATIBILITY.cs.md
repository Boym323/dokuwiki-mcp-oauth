# Kompatibilita

**Čeština** | [English](COMPATIBILITY.en.md) · [Rozcestník](README.md)

Stav důkazů k 3. 12. 2026; nejde o záruku funkčnosti všech kombinací. Vydaná verze v0.8.2, rozšířená akceptace v nevydané hlavní větvi po PR #51.

| Prostředí | Úroveň ověření | Omezení |
|---|---|---|
| DokuWiki Mort 2026-07-14c, PHP 8.4.28 CLI, Ubuntu CI | E2E PASS v PR #51 | lokální HTTPS, syntetická data |
| Stejný DokuWiki, PHP 8.5.13 CLI, Ubuntu CI | E2E PASS v PR #51 | nikoli produkční FPM |
| Synology Web Station, PHP 8.4, Mort c | základní nedestruktivní akceptace vydané v0.8.2 | zátěž, obnova, instalované hashe a přenosy otevřené |
| Ubuntu CI, Mort c, Nginx/PHP-FPM 8.4.28 | E2E PASS na původním head [PR #52](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47200693082), po integraci nové CI nutné | lokální TLS proxy, společný UID, syntetická data |
| Debian/LXC + Nginx/PHP-FPM | navrženo | neověřeno |
| Apache/PHP-FPM | navrženo | neověřeno |
| Ostatní vydání DokuWiki, verze PHP pod 8.4 | nepokryto | média mají přesnou kontrolu prověřené verze; PHP pod 8.4 nesplňuje požadavek Composeru |

Upstream MCP v rozšířeném CI je připnut na `c44faefa170c63435ccd19c3a25e84e2e2a24c53`; naměřený SHA-256 archivu Mort c není nezávislé ověření jeho původu. Po změně DokuWiki nebo upstreamu znovu prověřit ACL a mediální guard; nepovolovat neznámou kombinaci automaticky.

Důkazy: [vydání 0.8.2](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v0.8.2), [publikační CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494), [PR #51](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/51), [main E2E](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47195765568). Klientská podpora OAuth, fileParams a pickeru závisí na konkrétním klientovi a účtu, nikoli pouze na PHP. Viz [instalace](INSTALACE.cs.md), [akceptace](RELEASE_READINESS.cs.md).
