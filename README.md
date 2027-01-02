# Leiterrunde

**Eine Nextcloud-App für Leiterrunden und Jugendgruppen:** Personen, Rollen, Dokumente und eine gemeinsame Übersicht. Weitere Apps ergänzen Veranstaltungen, Finanzen, Schulungen und den Messdienerplan. Alle Daten bleiben in eurer eigenen Nextcloud.

*English: a Nextcloud app to run a youth leader team, with people, roles, documents and an overview. The interface is available in German and English.*

[Im Nextcloud App Store](https://apps.nextcloud.com/apps/leiterrunde) · [Alle Versionen](https://github.com/ollimaz/leiterrunde/releases) · [Änderungen](CHANGELOG.de.md) · [Fehler melden](https://github.com/ollimaz/leiterrunde/issues)

![Übersicht mit offenen Aufgaben, Finanzen, Schulungsstand und Anmeldungen](.github/screenshots/uebersicht.png)

## Was die App kann

- **Übersicht:** Was ist zu erledigen, wie steht die Kasse, wer ist einsatzbereit? Alle installierten Apps liefern ihre Zahlen auf eine Seite.
- **Personen:** Adressen, Funktionen, Status und eigene Felder. Vorhandene Listen lassen sich als CSV-Datei importieren.
- **Gruppen nach Status:** Bekommt eine Person einen neuen Status, wird ihr Nextcloud-Konto von selbst zu den passenden Gruppen hinzugefügt oder daraus entfernt. Die Regeln legt ein Nextcloud-Administrator fest.
- **Aufgabenliste:** Wer macht was in der Runde, mit Erklärung zu jeder Aufgabe. Eintragen geht reihum an einem Laptop oder jede Person für sich, auf Wunsch mit Nextcloud-Gruppe und Ordner je Aufgabe.
- **Termine:** Regelmäßige und einzelne Termine mit Einladung und Rückmeldung, dazu Räume und Autos ohne Doppelbuchung. Alles erscheint auch im Nextcloud-Kalender und damit auf dem Handy.
- **Geburtstage:** eine eigene Ansicht bei den Personen und auf dem Nextcloud-Dashboard.
- **Dokumente zum Unterschreiben:** zum Beispiel ein Datenschutzformular. Unterschrieben wird durch Zeichnen, Tippen oder Hochladen, und ihr seht, wer noch fehlt.
- **Mein Profil:** Jede Person sieht ihre eigenen Daten und offenen Dokumente.
- **Rollen und Rechte:** Leitung, Vorstand, Kasse, Schulung und Admin. Ihr legt fest, wer was sehen und ändern darf.
- **Änderungsprotokoll:** Bei jeder Person ist nachvollziehbar, wer was geändert hat.

![Personen mit Funktion und Status](.github/screenshots/personen.png)

## Die Apps der Leiterrunde

| App | Wofür |
|---|---|
| [Leiterrunde](https://github.com/ollimaz/leiterrunde) | Personen, Rollen und Rechte, Dokumente. Grundlage für alle anderen Apps |
| [Veranstaltungen](https://github.com/ollimaz/leiterrunde_veranstaltungen) | Freizeiten und Aktionen mit Anmeldungen, Familien, Nachrichten und Kiosk |
| [Finanzen](https://github.com/ollimaz/leiterrunde_finanzen) | Auslagen, Zahlungseingänge, Bankkonten |
| [Schulungen](https://github.com/ollimaz/leiterrunde_schulungen) | Nachweise, Führungszeugnisse, Erinnerungen |
| [Messdienerplan](https://github.com/ollimaz/leiterrunde_messdienerplan) | Dienstplan mit Abfrage und automatischer Einteilung |
| [Leiterrunde Anmeldung](https://github.com/ollimaz/leiterrunde-anmeldung) | WordPress-Plugin: Anmeldung auf eurer Website |

## Installation

Ihr braucht Nextcloud 29 bis 36.

1. In Nextcloud als Administrator „Apps“ öffnen, nach „Leiterrunde“ suchen und die App installieren.
2. Unter „Konten“ diese Gruppen anlegen und eure Leute zuordnen: `leiterrunde_leiter`, `leiterrunde_vorstand`, `leiterrunde_kasse`, `leiterrunde_schulung` und `leiterrunde_admin`. Habt ihr schon passende Gruppen, könnt ihr stattdessen diese den Rollen zuordnen.
3. In den Verwaltungseinstellungen unter „Leiterrunde“ die Rollen, Rechte, Ablage der Dokumente und Benachrichtigungen prüfen.
4. Danach die weiteren Apps installieren, die ihr braucht.

Fehlt jemandem ein Menüpunkt, fehlt meist die Gruppe oder das Recht.

## For developers

This part is in English, like the source code.

### Install from source

```bash
cd /path/to/nextcloud/apps
git clone https://github.com/ollimaz/leiterrunde.git
occ app:enable leiterrunde
```

Requires PHP 8.1 or newer. Enable this core app **before** any module app. Module apps show a notice and their background jobs do nothing while the core app is missing.

The core app stores uploaded documents through a configurable storage user and path templates per document type (`nachweis`, `beleg`; pdf, jpg, png, heic up to 20 MB). Modules plug in through the `IModule` contract and the `ModuleRegistry`.

### Extension contracts (`lib/Module/`)

Modules register via `RegisterModulesEvent` (listener in the module's
`Application::register()`, referencing the event class as a string):
`registerModule(IModule)` and `registerProvider(interface, impl)`.

- `IModule`: `getId`, `getLabel`, `getNavUrl`, `getCapabilities(): CapabilityDefinition[]`, `getDocumentTypes(): DocumentType[]`, `getOverviewTiles(IUser): OverviewTile[]`
- Provider interfaces implemented by modules: `ITrainingCheckProvider::betreuerCheck`, `IObligationProvider::{ensure, cancelIfUnpaid, status}`, `ISyncHandler::handle`
- `ModuleRegistry`: `modules()`, `provider($interface)` (null when a module is inactive → features degrade gracefully), `capabilities()`, `documentTypes()`

To add a new module: implement `IModule` + an event listener + optional
`registerProvider` calls, declare capabilities as `CapabilityDefinition`
(role-based, `lockedToRoles` for non-editable rights), a `DocumentType` for the
document storage, and mount the UI via `mountApp` from `js/lr-common.mjs`.

### Roles & permissions

Fixed roles: `leiter`, `vorstand`, `kasse`, `schulung`, `admin` plus the
pseudo-roles `any` (member of any role) and `nca` (only `app.access` +
`settings.manage`). Assignment lives in `role_groups` (role → groups) and
`role_caps` (capability → roles) in the app config; defaults come from
`CapabilityDefinition.defaultRoles`.

Admin settings (Administration → Leiterrunde): "Roles & permissions" (matrix with
warnings: role without group), "Document storage", "Notifications" (role-based recipients
`notify_roles_<type>`), plus one page per module.

### API

Authentication: session + `requesttoken`, or HTTP Basic (app password) +
`OCS-APIRequest: true`. Errors are returned as `{"error":"…"}`.

Base path `/apps/leiterrunde/api`:

| Verb | Paths |
|---|---|
| GET | `/me`, `/overview`, `/persons`, `/persons/birthdays`, `/persons/options`, `/persons/{id}`, `/persons/{id}/audit`, `/settings`, `/settings/roles`, `/settings/storage`, `/settings/storage/user-check`, `/groups`, `/users`, `/audit` |
| POST | `/persons`, `/persons/import`, `/settings/secret/regenerate`, `/sync` |
| PUT | `/persons/{id}`, `/settings`, `/settings/roles`, `/settings/storage` |
| DELETE | `/persons/{id}` |

### Sync protocol

`POST /apps/leiterrunde/api/sync` — the core app verifies
`hash_hmac('sha256', "<raw-ts>\n<raw-body>", shared_secret)` (headers
`X-LR-Signature`, `X-LR-Timestamp`; 300 s clock skew, `hash_equals`,
brute-force throttling for invalid signatures only) and delegates to the registered `ISyncHandler`, or
replies `503 {"error":"Veranstaltungen-Modul nicht aktiv"}` when no sync-capable
module is active.

Inbound payload: `{action, registration}`; `registration.id` is required (400),
`status` ∈ {active,cancelled}, `payment_state` ∈ {open,paid,waived}; 404 for
unknown event/registration, 400 for invalid JSON/action. Obligation rules are
delegated to `IObligationProvider` (reference format
`EVT<local event_id>-REG<remote_reg_id>`).

Signature example:

```bash
BODY='{"action":"registration","registration":{"id":"42","event_id":"wp-123","name":"A","status":"active"}}'
TS=$(date +%s); SIG=$(php -r 'echo hash_hmac("sha256",$argv[1]."\n".$argv[2],$argv[3]);' "$TS" "$BODY" '<secret>')
curl -X POST -H "X-LR-Timestamp: $TS" -H "X-LR-Signature: $SIG" -d "$BODY" \
  https://cloud.example.com/index.php/apps/leiterrunde/api/sync
```

### Localization

Source strings are English; the maintained translation is German (informal
"du", also used for `de_DE`). Other languages fall back to English. Only
`l10n/de.json` is maintained — `de.js`, `de_DE.json` and `de_DE.js` are
generated by `php l10n-tools/build.php <app-id> [...]` (see
[l10n-tools](l10n-tools/)).

Dates, numbers and money amounts follow the Nextcloud user's locale. Status
codes stored in the database, CSV column headers, sync payloads and storage
path placeholders are deliberately not translated.

### Releasing

Every suite repo releases itself through `.github/workflows/release.yml`.
Bump the version on `main`, then push a matching annotated tag. The text below
the first line of the tag message becomes the release notes:

```bash
sed -i 's|<version>OLD</version>|<version>NEW</version>|' appinfo/info.xml
git commit -am 'chore: release vNEW'
git tag -a vNEW -m vNEW -m '* What changed'
git push origin main vNEW
```

The workflow runs the tests and a [Rafter](https://rafter.so) scan, and then waits
for an approval under *Actions*. Every Rafter error or warning stops the release.
Reviewed false positives go into `.rafter.yml`, each with a reason.
After the approval it signs the app, creates the GitHub release and publishes
it in the [app store](https://apps.nextcloud.com). Do not create the GitHub
release by hand. Release the core app first when a module needs its new version.

The approval belongs to the environment `app-store` (*Settings > Environments*):

- required reviewer, no bypass for administrators
- deployments only from tags matching `v*`
- secrets `APP_PRIVATE_KEY` (content of `<appid>.key`) and `APPSTORE_TOKEN`
  (from the app store account). Set them in the environment, never as
  repository secrets, because those are not protected by the approval.

The Rafter scan reads `RAFTER_API_KEY` from the environment `rafter`. Only `main`
and `v*` tags can use it. A manual run of the workflow on `main` does the tests and
the scan without releasing anything. Each scan counts towards the monthly quota.

`.github/app-store.crt` is the public certificate of the app. It is part of
every released archive and not a secret. If a private key ever leaks, revoke
it as described in the [app store developer
guide](https://nextcloudappstore.readthedocs.io/en/latest/developer.html).

### Development

Each app ships self-contained unit tests (OCP stubs, no Nextcloud bootstrap
required):

```bash
cd tests && phpunit -c phpunit.xml
```

`tests/unit/L10nTest.php` verifies that every source string has a German
translation, no orphaned entries exist, generated files are in sync and no
German literals appear in the code.

## Lizenz

[AGPL-3.0-or-later](LICENSE)
