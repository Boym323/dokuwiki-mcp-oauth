# DokuWiki catalog submission draft

**Unreleased numeric candidate v1.0.0 is for isolated acceptance only.** The guide and installer links below still describe published stable v0.8.2; v1.0.0-rc.1 is an older prerelease. Do not publish or deploy the development ZIP in production. See [updates](UPDATES.md) for the test installation procedure.

[Čeština](CATALOG.cs.md) | **English**

[Home](../README.en.md)

Not submitted yet.

## Before submission

- Verify the published installation ZIP and SHA-256.
- Validate real ChatGPT connectivity on an isolated wiki and complete an independent security review.
- Check whether the plugin ID mcpoauth is available.
- Use a maintainer account on dokuwiki.org and create plugin:mcpoauth using the current catalog template.
- Add a contact email only with maintainer consent; upload the public icon or a sanitized screenshot from a test wiki.

## Proposed metadata

```text
====== MCP OAuth Plugin ======

---- plugin ----
description: Connect DokuWiki to ChatGPT over MCP and OAuth with read access and explicitly restricted writes.
author     : Boym323
type       : admin
lastupdate : 2026-12-03
depends    : mcp
tags       : mcp, oauth, api, ai, authentication
downloadurl: https://github.com/Boym323/dokuwiki-mcp-oauth/releases/download/v0.8.2/mcpoauth-v0.8.2.zip
sourcerepo : https://github.com/Boym323/dokuwiki-mcp-oauth
bugtracker : https://github.com/Boym323/dokuwiki-mcp-oauth/issues
----

Guide for v0.8.2; verify the published stable release before installation. Requires PHP 8.4 and the original MCP plugin. Each hosting environment requires separate validation.

Documentation: [[https://github.com/Boym323/dokuwiki-mcp-oauth|Čeština]] · [[https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/README.en.md|English]]
```

The download URL must point to the actual release ZIP including Composer dependencies, not an automatically generated source archive. lastupdate must match the date in plugin.info.txt. DokuWiki compares dates, not semantic versions; releases on the same day are not distinguished by its automatic update check. Do not invent a future release date; use the MCP OAuth semantic-version updater or manual installation of a verified ZIP for same-day updates.

Icon: [logo.svg](../logo.svg). The catalog thumbnail remains the default until a public catalog entry includes it.

Reference: https://www.dokuwiki.org/plugins
