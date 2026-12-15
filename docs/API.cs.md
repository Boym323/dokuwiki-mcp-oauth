# MCP rozhraní

**Čeština** | [English](API.en.md) · [Rozcestník](README.md)

## Kontrakt nástrojů

Výchozí kontrakt 43 názvů ověřený ve všech 32 kombinacích pěti scopes (`tests/api_contract.php`). Uvedené scopes jsou nutné, nikoli postačující; konfigurace, nativní ACL, dostupnost formátu, preconditions a potvrzení se vyhodnocují samostatně. Discovery popisuje konfigurované možnosti, aktuální grant ověřit `core_getAccessStatus`. Následující tabulka není úplnou JSON schémou; přesné argumenty číst z `tools/list` a zdroje `src/ToolPolicy.php`.

| Nutné scopes | Nástroje |
|---|---|
| `wiki:read` | `core_getAccessStatus`, `core_whoAmI`, `core_getWikiVersion`, `core_aclCheck`, `core_listPages`, `core_searchPages`, `core_getPage`, `core_getPageInfo`, `core_getPageHistory`, `core_getPageLinks`, `core_getRecentPageChanges` |
| `wiki:read` + `wiki:write` | `core_savePage`, `core_appendPage` |
| `wiki:read` + `wiki:write` + `wiki:delete` | `core_deletePage` |
| `wiki:read` + `wiki:media:read` | `core_listMedia`, `core_getMediaInfo`, `core_getMediaHistory`, `core_getMediaUsage`, `core_getMedia`, `core_searchMedia`, `core_getMediaInventory`, `core_auditMedia`, `core_getMediaDigest`, `core_getMediaDownloadLink`, `core_probeMediaFile`, `core_openMediaPicker`, `core_pickerProbeMediaFile`, `core_inspectMediaFile`, `core_pickerExportMedia` |
| `wiki:read` + `wiki:media:write` | `core_preflightMediaUpload`, `core_uploadMedia`, `core_replaceMedia`, `core_deleteMedia`, `core_restoreMedia`, `core_uploadMediaFile`, `core_replaceMediaFile`, `core_pickerUploadMediaFile`, `core_pickerReplaceMediaFile`, `core_uploadMediaFiles` |
| `wiki:read` + `wiki:media:read` + `wiki:media:write` | `core_copyMedia`, `core_moveMedia`, `core_preflightMediaMove` |
| `wiki:read` + `wiki:write` + `wiki:media:read` | `core_appendMediaLinks` |

## Protokol a bezpečné použití

- JSON-RPC 2.0: initialize, ping, notifications/initialized, notifications/cancelled, tools/list, tools/call; resources/list a resources/read pouze pro statický picker `ui://mcpoauth/media-picker.html`. Soukromé nativní intenty nejsou veřejné API.
- Neautorizovaný požadavek vyžaduje OAuth; chybějící scope nepovoluje operaci. ACL odmítnutí, JSON-RPC chyba a tool isError jsou odlišné od úspěchu HTTP. Konkrétní chybové kategorie a postupy viz [diagnostika](DIAGNOSTIKA.cs.md).
- Potvrzení save/append vyžaduje shodu normalizovaného obsahu a nativního MD5 a kontrolu aktuální revize po read-back. Nativní MD5 je z oříznutého textu, proto se kontroluje i celý text. Pokud plugin nebo dynamická šablona změní obsah, výsledek může být nepotvrzený, i když zápis proběhl. Po takové odpovědi znovu načíst stav, nikdy automaticky neopakovat append. Není to atomická transakce s externími editory.
- Před změnou stránky načíst obsah a aktuální revizi/MD5; vytvoření, editace a explicitní mazání mají rozdílné preconditions. Mazání stránky vyžaduje confirm; wildcard je nastavení, nikoli ID požadavku.
- Před změnou média zkontrolovat cílovou politiku, formát, revizi a SHA-256 podle operace; přesun vyžaduje potvrzení, dávka není atomická. Po timeoutu či media_guard_busy ověřit stav před opakováním. Viz [média](MEDIA.cs.md).
- Nepřidávat nástroje, scope ani argumenty bez aktualizace kontraktu, schématu, CZ/EN dokumentace a negativních testů. Kompatibilita skutečného klienta se ověřuje odděleně.
