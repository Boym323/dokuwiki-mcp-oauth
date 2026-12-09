# Vydávání verzí

**Čeština** | [English](RELEASING.en.md) · [Rozcestník](README.md)

## Před vydáním

1. Vlastník schválí rozsah a cílovou SemVer verzi. Odlišit serverový PHP plugin od verze aplikace klienta. Doložit uzavření relevantních [akceptačních podmínek](RELEASE_READINESS.cs.md), případné výjimky zaznamenat výslovným rozhodnutím vlastníka.
2. V samostatném PR sladit VERSION, plugin.info.txt, CZ/EN návody, Composer lockfile (pokud se mění), oba changelogy a přesný stable tag/publikační workflow. Nevydané změny přesunout do nové sekce, zachovat starou historii. Datum katalogu musí odpovídat plugin.info.txt, nikoli uměle posunutému datu.
3. Ověřit přesný head a aktuální base, všechny povinné CI včetně PHP 8.4/8.5 E2E a round-trip artefaktu. Změny updateru ověřit s publikovaným předchůdcem a rollbackem. Pozor na povinný mezikrok v0.8.1 pro přechod na PSR-7 3.x.
4. Po schválení sloučit. Přípravu vydání spustit výslovně pro ověřený commit a přesný CI artefakt; vytvořit draft, ověřit assety zpětným stažením a teprve poté samostatně zveřejnit po schválení. Automatická plánovaná publikace je povolena pro přesně autorizované běžné vydání a úzkou kompatibilitní výjimku níže. Existující release, nejasný stav nebo chyba API nesmí přepsat asset.
5. Ověřit tag/commit, skutečný instalační ZIP s vendor, SHA-256 a stav release. Automatický source ZIP není instalátor. Stávající publikované assety nepřepisovat; opravu vydat pod novou verzí.

## Provoz

Instalaci schvaluje správce cílového prostředí: zálohovat kód, conf/data a privátní OAuth stav konzistentně, odstavit provoz a workery podle [aktualizace](AKTUALIZACE.cs.md), restartovat a ověřit verzi, identitu, scope, ACL, guard, čtení, povolené testovací operace a monitoring. Při chybě použít ověřený rollback; návrat kódu neobnovuje data. Výsledek, důkaz a zbývající riziko evidovat v autorizované provozní dokumentaci. Pouhé vydání není nasazení.

Veřejná licence a katalog vyžadují vlastní rozhodnutí a [kontrolu](CATALOG.cs.md). Zelené CI samo nepovoluje publikaci.

## Skutečné vydání 1.0.0 a stávající workflow

[v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0) byla zveřejněna správcem 7. 12. 2026 jako stabilní Latest na commitu `db09e634ea2d13685765e2193cce1e02f54941d0`. Původní instalační artefakt 15926140846 byl ověřen a připraven jako draft v [CI 47903849846](https://github.com/Boym323/dokuwiki-mcp-oauth/actions/runs/47903849846), bez rebuildu. Publikovaný RC1 zůstává neměnný prerelease. Zveřejnění neznamená uzavření všech akceptačních podmínek.

Po PR #64 je na main ruční workflow `.github/workflows/prepare-v100-draft.yml` určené výhradně pro zmrazený kandidát 1.0.0. Režim `verify` kontroluje původní artefakt, `draft` je pouze příprava neveřejného vydání a odmítá existující tag/release. Nepoužívat draft režim pro již vydanou 1.0.0; pro další verzi připravit a otestovat samostatný postup s přesným novým commitem a artefaktem. Standardní CI produkuje kandidáty bez publikace. Žádné automatické stabilní vydání ani schedule; neměnit původní ZIP/tag. Podrobnosti viz [stav akceptace](RELEASE_READINESS.cs.md).

## Obecná příprava stabilního draftu (kandidát v1.0.1)

Po sloučení a úspěchu obou main push CI použijte ruční workflow `prepare-stable-draft.yml`. Zadejte přesný aktuální main commit, ID běhů ci.yml a compatibility.yml, ID původního artefaktu mcpoauth-candidate a očekávaný SHA-256 vnějšího archivu i instalátoru. Nejprve režim verify, následně výslovně schválený draft. Verze/tag se odvodí z VERSION. Workflow kontroluje původní artefakt, manifest, poznámky, SHA-256, nepřítomnost tagu/release a porovnání s poslední stabilní verzí. Nepřepisuje soubory ani nic nepublikuje. Po zpětném ověření obou souborů správce samostatně rozhodne o publikaci; při neúplném draftu neopakujte vytvoření ani nemažte assety automaticky. Historický workflow 1.0.0 není určen pro další verze. Nový postup musí před použitím projít CI, review a praktickou zkouškou režimu verify.

## Automatické kompatibilitní opravné vydání (výjimka schválená vlastníkem)

Po splnění přísné [politiky kompatibility](COMPATIBILITY.cs.md) se automaticky generuje PR s následující patch verzí, oběma changelogy, metadata pluginu a zdrojové verze v návodech. Automatický postup je možný pouze pokud main přesně odpovídá poslední vydané stabilní verzi, sekce Nevydáno je prázdná, změny upstreamu jsou pouze VERSION a všechna pravidla PR jsou splněna. Jiné změny či nevydaná práce přecházejí na ruční postup. Squash commit obsahuje přesné ID návrhu, běhů a headu; `auto-compat-release.yml` každou hodinu ověří jeho původ, totožnost stromů, verzi a pravidla. Při chybějících main CI vyvolá explicitní workflow_dispatch; neúspěšné nebo neúplné CI blokují publikaci. Ověřuje i migraci z bezprostředního publikovaného předchůdce v běžné CI. Ověřený původní CI artefakt, manifest, SHA-256 a všechny neveřejné zdrojové bajty mimo vendor se porovnají s přesným Git stromem; bez rebuildu. Vytvoří draft, stáhne zpět a ověří oba assety; po opětovné kontrole main, CI, původní verze a pravidel publikuje přesné ID draftu a ověří tag a Latest. Existující tag/release nebo neúplný draft se nikdy nepřepisuje, vyžaduje ruční zásah. Významné verze, funkční změny, nezávislý audit, distribuční oprávnění a produkční akceptace nejsou tímto automaticky schváleny; výjimka nahrazuje pouze samostatný souhlas s publikací takto omezené opravy. Instalaci schvaluje správce cílového prostředí. Praktická zkouška automatické publikace dosud neprovedena.

## Automatická publikace výslovně schváleného běžného vydání

Vlastník může po kontrole přesného PR a jeho CI schválit celé vydání jedním squash merge. Titulek commitu musí být přesně `release: authorize vX.Y.Z [PR N]`, tělo jediný řádek `mcpoauth-owner-release-v1 HEAD_SHA` s úplným SHA schváleného PR. Autorizaci GitHub API potvrdí skutečným účtem vlastníka jako merged_by, uzavřeným PR ve stejném repozitáři, shodou merge commitu, stromu a předka a verzí VERSION. Bez markeru se nic nepublikuje. Změna main autorizaci zneplatní; žádné obecné povolení budoucích release. CI PR musí být úspěšná; workflow `publish-approved-release.yml` při push, po úspěšném dokončení main CI a při hodinové kontrole vyžaduje úspěšnou CI na přesném main, případné chybějící běhy spustí explicitně. Použije původní CI artefakt, ověří SHA-256, manifest, shodu nevevendorových souborů se stromem, poznámky, rostoucí stabilní verzi a předchozí tag. Připraví neveřejný draft, stáhne oba assety, znovu prověří autorizaci/main/CI a publikuje přesné ID draftu, ověří tag a Latest. Při chybě, existujícím tagu nebo neúplném draftu bez přepisu; ruční recovery. Tento souhlas nahrazuje samostatný klik pro publikaci, nikoli nezávislý audit, distribuční oprávnění nebo provozní akceptaci; jejich stav musí být výslovně doložen vlastníkem. Instalace zůstává ruční. Ruční verify/draft workflow a úzká automatická kompatibilitní politika zachovány. Praktický test publikace dosud nedoložen.
