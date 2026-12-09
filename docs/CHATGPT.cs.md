# Připojení ChatGPT přímo k DokuWiki

**Verze zdroje / Source version: v1.0.1.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


**Historická ověřená základna je [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), publikované 7. 12. 2026.** Používejte pouze zveřejněný instalační ZIP s ověřeným SHA-256. Nové nasazení nejprve ověřte v izolovaném prostředí; viz [akceptace](RELEASE_READINESS.cs.md).

**Čeština** | [English](CHATGPT.md)

[Úvod](../README.md) · [Průvodce](PRUVODCE.cs.md) · [Instalace](INSTALACE.cs.md) · [Diagnostika](DIAGNOSTIKA.cs.md)

Návod pro vydaný kód v1.0.0; dostupnost ověřeného balíčku kontrolujte v Releases. Dostupnost vlastních MCP pluginů a možností zápisu závisí na účtu/klientovi ChatGPT. Zobrazení konfiguračního formuláře samo o sobě nepotvrzuje funkční připojení ani možnost zápisu.

## 1. Získání callback URL

V ChatGPT otevřete správu vlastních pluginů/konektorů MCP a vytvořte nový. Vyberte Adresa URL serveru, OAuth a Uživatelem definovaný klient OAuth. Z rozšířených nastavení zkopírujte přesnou URL zpětného volání do průvodce DokuWiki MCP OAuth (nebo do soukromého local.php při ruční konfiguraci). Pokud klient vyžaduje nejprve funkční metadata, lze zkusit ruční vyplnění polí; nepoužívejte odhadnutý callback ani wildcard. Pokud URL nelze získat, zastavte konfiguraci a řešte to před aktivací.

## 2. Hodnoty ve formuláři

Příklad pro vlastní doménu wiki v kořeni webu:

| Pole | Hodnota |
|---|---|
| Název | DokuWiki |
| Popis | Čtení a řízená aktualizace dokumentace |
| Připojení | Adresa URL serveru (ne Tunel) |
| Adresa serveru | https://wiki.example.invalid/lib/plugins/mcpoauth/mcp.php |
| Ověřování | OAuth |
| Registrace klienta | Uživatelem definovaný klient OAuth |
| URL zpětného volání | Přesná URL zobrazená ChatGPT |
| ID klienta | Vygenerované průvodcem; musí souhlasit s local.php |
| Tajný klíč klienta | Původní náhodný client secret, nikoliv jeho hash |
| Metoda ověřování token endpointu | client_secret_basic (podporován je i client_secret_post) |
| Základní rozsah | wiki:read |
| Výchozí rozsah | wiki:read |
| PKCE | S256 |
| OIDC | Vypnuto |
| Registrace URL | Prázdná |

Do tajného klíče nevkládejte nativní DokuWiki API token. Ten zůstává pouze na serveru.

Pokud discovery nevyplní údaje automaticky, použijte tyto hodnoty (nahraďte doménu):

| OAuth pole | Hodnota |
|---|---|
| Autorizační URL | https://wiki.example.invalid/lib/plugins/mcpoauth/oauth.php?action=authorize |
| URL tokenu | https://wiki.example.invalid/lib/plugins/mcpoauth/oauth.php?action=token |
| Základní URL autorizačního serveru (issuer) | https://wiki.example.invalid/lib/plugins/mcpoauth |
| Zdroj (resource) | https://wiki.example.invalid/lib/plugins/mcpoauth/mcp.php |

Před vytvořením zkontrolujte důvěryhodnost serveru a oprávnění. Potvrďte rizika pouze v případě, že jde o vaši vlastní instalaci.

## 3. Autorizace

V prohlížeči, který se používá pro OAuth, se přihlaste do vlastní DokuWiki jako nakonfigurovaný neadministrátorský účet. Pokud máte běžně otevřenou relaci administrátora, použijte oddělený profil/prohlížeč, pokud jej klient pro autorizaci podporuje. Autorizace s admin účtem je záměrně zamítnuta. Na vlastní doméně potvrďte souhlas s wiki:read. Pokud se zobrazí výzva k přihlášení, otevřete wiki v další kartě, přihlaste se a obnovte autorizační stránku.

## 4. Akceptační test v chatu

Po připojení vyberte plugin DokuWiki v nabídce nástrojů a požádejte postupně:

1. „Pomocí DokuWiki MCP ověř, pod jakým účtem jsi přihlášený.“
2. „Vyhledej stránky obsahující Node-RED. Nic neměň.“
3. „Načti stránku nodered a informaci o její revizi. Nic neupravuj.“

Jde o příklad názvu stránky, použijte existující ID ve své wiki. Ověřte, že core_whoAmI hlásí očekávaný účet, skupinu mcp, isadmin=false a ismanager=false. Vyzkoušejte zamítnutí čtení stránky, ke které účet podle ACL přístup nemá. Discovery popisuje konfiguraci serveru; bez příslušného uděleného rozsahu musí být zápis odmítnut před operací a může vyvolat nový OAuth souhlas. Znovu ověřte připojení po vypršení krátkodobého tokenu (15 minut), aby se prokázala obnova relace. Automatické CI testy nejsou důkazem kompatibility s konkrétním účtem ChatGPT.

## 5. Zápis (až po bezpečnostní kontrole)

Po úspěšném read-only testu a nezávislé kontrole použijte izolovanou testovací wiki. V administračním průvodci povolte omezený zápis a zadejte pouze vyhrazené testovací ID (odpovídá enable_writes=true a write_pages v ruční konfiguraci). Uložením se odvolají současné tokeny; pro trvalou revokaci ručně spravované konfigurace postupujte podle instalačního návodu. Odpojte a znovu autorizujte konektor s rozsahy wiki:read a wiki:write.

Základní testovací scénář:

- Vytvořit testovací stránku s expected_revision=0 a expected_hash="".
- Načíst core_getPageInfo, následně uložit nebo připojit text s aktuálním expected_revision a expected_hash.
- Ověřit obsah a historii pomocí core_getPage a core_getPageHistory.
- Pokus o uložení se starým hashem/revizí, prázdným textem, zakázaným ID a administrátorským nástrojem musí skončit odmítnutím.
- Pokud výsledek zápisu není jednoznačný, nejprve znovu načtěte stránku a historii. Neposílejte slepě stejný požadavek.

Při zápisu nepoužívejte souběžně tentýž servisní účet mimo tuto bránu. Brána používá místní zámek a wiki lock, nejedná se však o univerzální transakci proti libovolným přímým změnám souborů či API. Až po validaci přidejte do write_pages konkrétní skutečné stránky. Před úpravou existující dokumentace vždy načtěte původní obsah a zachovejte kontext i revize.

Pro zápis do celé wiki zadejte v administraci MCP OAuth samotnou `*` do seznamu povolených stránek, povolte zápis a potvrďte uložení. ACL účtu MCP nadále platí. Po změně znovu autorizujte ChatGPT.

Při chybě `invalid_origin` během přechodu na autorizační stránku aktualizujte plugin alespoň na v0.2.6. Tato verze rozlišuje navigaci OAuth od MCP a neoslabuje kontrolu Origin na MCP ani tokenovém endpointu. Pokud chyba přetrvává, ověřte, zda nastala při otevření souhlasu, jeho potvrzení, nebo výměně tokenu; nezveřejňujte tajné údaje.

Při chybě `access_denied` po stisknutí Povolit ve v0.2.7 zaznamenejte pouze diagnostický kód z obrazovky (např. `consent_not_found`, `csrf_missing`, `request_changed`, `consent_expired`, `session_save_failed`). Nesdílejte autorizační URL, kódy, cookies ani tajné klíče. Přihlaste se jako účet MCP ve stejném prohlížeči a zahajte novou autorizaci; staré formuláře po aktualizaci nefungují. Souhlas je platný deset minut, autorizační kód nadále tři minuty.

Pokud první kliknutí na Povolit zdánlivě nic neudělá a druhé vrátí `consent_not_found`, prohlížeč mohl zablokovat návrat na callback. Od v0.2.8 CSP autorizační stránky povoluje původ registrované callback adresy. Zahajte nový pokus. Při dalším selhání ověřte v konzoli prohlížeče porušení CSP a HTTP stav POST (bez sdílení URL s kódem či state). Další CSP může přidávat reverzní proxy; neuvolňujte CSP globálně.

## 6. Přílohy a rozsahy

Ověřte core_getAccessStatus: granted_scopes jsou skutečně udělené rozsahy, configured_scopes serverová konfigurace. wiki:read je základ, wiki:write zápis stránek, wiki:media:read čtení příloh a wiki:media:write jejich zápis. Při chybějícím scope potvrďte nový OAuth souhlas. Ověřte malý testovací upload, SHA-256 a zamítnutí zakázaného cíle. Skutečné fileParams a picker/export závisejí na klientovi; testujte s reálnou přílohou. [Správa příloh](MEDIA.cs.md).

### Výslovné mazání stránek (od v0.6.2; wildcard od v0.6.4)

Výchozí stav je vypnuto. Správce uvede jednotlivá přesná ID ve zvláštním seznamu pro mazání, který musí být podmnožinou povoleného zápisu. Je-li zápis povolen pro celou wiki (`*`), může správce výslovně povolit také samotnou `*` v seznamu mazání; kombinace s ID nejsou povoleny. Při každém volání je stále nutné konkrétní ID stránky, nikoliv `*`. Diagnostika `page_delete_acl_all` označuje tento režim. Uložení odvolá tokeny. Po novém souhlasu `wiki:delete` spolu s `wiki:read` a `wiki:write` je dostupný `core_deletePage` s aktuální revizí, MD5 a `confirm: true`. Běžný prázdný zápis zůstává zakázán. Operace kontroluje ACL, zámek a viditelné indexované zpětné odkazy; index může být neúplný, správce musí předem zkontrolovat i ostatní odkazy. Historie zůstává, nejde o bezpečné vymazání tajemství. Po nejednoznačném výsledku znovu načtěte stav, neopakujte automaticky.
