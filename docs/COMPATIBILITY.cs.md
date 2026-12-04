# Kompatibilita

**Čeština** | [English](COMPATIBILITY.en.md) · [Rozcestník](README.md)

Stav důkazů k 4. 12. 2026, nikoli záruka všech kombinací. Stabilní v0.8.2; nevydaný main po PR #58 `067d77848c4e5851be74d814ea60d24fc2adfa8d`. Publikovaný RC1 je starší revize.

| Prostředí | Úroveň ověření | Omezení |
|---|---|---|
| DokuWiki Mort 2026-07-14c, PHP 8.4 a 8.5 CLI, Ubuntu CI | E2E a knihovní matice PASS | syntetická data a lokální HTTPS |
| Ubuntu CI, Mort c, Nginx/PHP-FPM 8.4 | dvě konfigurace včetně OPcache PASS | izolované CI, nikoli produkční hosting |
| Debian 13 + Nginx/PHP-FPM 8.4 | interní nativní HTTPS E2E a izolovaná obnova PASS | síťová formátová matice 52/53; RAR SKIP; skutečný klient neověřen |
| Synology Web Station, PHP 8.4, Mort c | základní akceptace vydané v0.8.2 | kandidát, zátěž, obnova, instalované hashe a přenosy otevřené |
| Apache/PHP-FPM | cílená TLS/UID sonda PASS | plná Apache E2E neověřena |
| Ostatní vydání DokuWiki, PHP pod 8.4 | nepokryto | přesný guard médií; PHP pod 8.4 nesplňuje požadavek Composeru |

Přesná baseline: [PHP CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47394028827) a [E2E CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47394028874) PASS, včetně artifact roundtrip. Finální kandidát vyžaduje nové CI; skutečné klientské přenosy, nezávislý audit a licence zůstávají otevřené.

Upstream MCP v rozšířeném CI je připnut na `c44faefa170c63435ccd19c3a25e84e2e2a24c53`; naměřený SHA-256 archivu Mort c není nezávislé ověření jeho původu. Po změně DokuWiki nebo upstreamu znovu prověřit ACL a mediální guard; nepovolovat neznámou kombinaci automaticky.

Důkazy: [vydání 0.8.2](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v0.8.2), [publikační CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494), [PR #51](https://github.com/Boym323/dokuwiki-mcp-oauth/pull/51), [main E2E](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47195765568). Klientská podpora OAuth, fileParams a pickeru závisí na konkrétním klientovi a účtu, nikoli pouze na PHP. Viz [instalace](INSTALACE.cs.md), [akceptace](RELEASE_READINESS.cs.md).
