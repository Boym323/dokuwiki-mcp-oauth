# Kompatibilita

**Čeština** | [English](COMPATIBILITY.en.md) · [Rozcestník](README.md)

Stav důkazů k 7. 12. 2026; nikoli záruka všech kombinací. Stabilní [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), commit `db09e634ea2d13685765e2193cce1e02f54941d0`.

| Prostředí | Úroveň ověření | Omezení |
|---|---|---|
| DokuWiki Mort 2026-07-14c, PHP 8.4 a 8.5 CLI, Ubuntu CI | E2E a knihovní matice PASS | syntetická data a lokální HTTPS |
| Ubuntu CI, Mort c, Nginx/PHP-FPM 8.4 | dvě konfigurace včetně OPcache PASS | izolované CI, nikoli produkční hosting |
| Debian 13 + Nginx/PHP-FPM 8.4 | interní nativní HTTPS E2E a izolovaná obnova staršího kandidáta PASS | přesný vydaný ZIP dosud na tomto hostu nepřetestován; RAR SKIP, skutečný klient neověřen |
| Synology Web Station, PHP 8.4, Mort c | základní živá akceptace vydané v1.0.0 | úplná zátěž, obnova, instalované hashe a přenosy otevřené |
| Apache/PHP-FPM | cílená TLS/UID sonda PASS | plná Apache E2E neověřena |
| Ostatní vydání DokuWiki, PHP pod 8.4 | nepokryto | přesný guard médií; PHP pod 8.4 nesplňuje požadavek Composeru |

Přesný vydaný commit: [PHP CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953037) a [E2E CI](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47502953072) 7/7 PASS včetně artifact roundtrip; samostatná anonymní API akceptace nedoložena. Skutečné klientské přenosy, nezávislý audit a distribuční práva zůstávají otevřené.

Nevydaná oprava pro Mort 2026-07-14d rozšiřuje pouze přesný allowlist. [Porovnání upstreamu c→d](https://github.com/dokuwiki/dokuwiki/compare/release-2026-07-14c...release-2026-07-14d) obsahuje jen VERSION a změnu zpracování data v doku.php, bez změn mediálních ACL nebo správy médií. Kladné a záporné kontraktové testy jsou doplněny; skutečný integrační retest Mort d a produkční akceptace zůstávají otevřené. Matice PASS pro Mort c není důkazem E2E na Mort d.

Upstream MCP v rozšířeném CI je připnut na `c44faefa170c63435ccd19c3a25e84e2e2a24c53`; naměřený SHA-256 archivu Mort c není nezávislé ověření jeho původu. Po změně DokuWiki nebo upstreamu znovu prověřit ACL a mediální guard; nepovolovat neznámou kombinaci automaticky.

Důkazy: [vydání 1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), [příprava původního artefaktu](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47903849846), [historická akceptace 0.8.2](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47191430494). Klientská podpora OAuth, fileParams a pickeru závisí na konkrétním klientovi a účtu, nikoli pouze na PHP. Viz [instalace](INSTALACE.cs.md), [akceptace](RELEASE_READINESS.cs.md).
