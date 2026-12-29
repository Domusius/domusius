# Domusius – modulstandard (v0.1)

Et modul er en mappe i `system/modules/<key>/`. Kernen finder, installerer og viser modulet ud fra
`module.json` og databasen. Kopiér `module-template/` (ligger i roden af repoet), omdøb mappen og ret `key` i `module.json`.

## 1. Mappestruktur

```
system/modules/<key>/
├── module.json          (påkrævet)  beskrivelse af modulet
├── init.php             (valgfri)   indlæses ved hver sidevisning, når modulet er aktivt
├── index.php            (påkrævet*) modulets side, vises på ?side=<key>
├── <key>.css            (valgfri)   modulets egen styling
├── widgets/
│   └── dashboard_view.php (valgfri) kort på dashboardet
├── admin/
│   └── settings.php     (valgfri)   modulets opsætning i admin
├── upgrades/
│   └── DB_<version>.php (valgfri)   databaseændringer, fx DB_0.01.php
└── uninstall.php        (valgfri)   fjerner modulets tabeller og indstillinger
```
\* Hvis `<key>.php` findes, bruges den i stedet for `index.php`.

## 2. module.json

| Felt | Påkrævet | Betydning |
|---|---|---|
| `key` | ja | Unikt id. Skal være identisk med mappenavnet og kolonnen `module_key` i databasen. Små bogstaver og bindestreg (`el-bil`). |
| `name` | ja | Navn der vises i admin og på dashboardet. |
| `description` | ja | Én linje om hvad modulet gør. |
| `version` | ja | Modulets databaseversion, fx `0.01`. Skal matche den nyeste `upgrades/DB_x.php`. |
| `db` | ja | `true`, hvis modulet har `upgrades/`. |
| `menu_title` | ja | Tekst i hovedmenuen. Menuen bygges af kernen. |
| `admin_menu_title` | nej | Tekst i admin-menuen (kræver `admin/settings.php`). |
| `requires` | nej | Liste af modul-nøgler, fx `["Elpriser"]`. **Skal være en liste `[]`**, ikke et objekt `{}`. |
| `permissions` | nej | Rettigheder, modulet har: `{"view": "Se opskrifter", "create": "Oprette opskrifter"}`. Se afsnit 7. Uden `permissions` er modulet åbent for alle godkendte brugere. |
| `protected` | kun kernen | `true` = kan ikke slås fra. Bruges kun af `core`, `system`, `users`. |

## 3. Hvad kernen gør for modulet

- **Side:** `?side=<key>` inkluderer `index.php`. `$pdo`, `$user` og `$site_name` er tilgængelige.
- **Menu:** hovedmenuen bygges fra tabellerne `modules` og `module_settings` (`menu_title`). Modulet skal ikke selv lave menupunkter.
- **Dashboard:** `widgets/dashboard_view.php` inkluderes i et kort. Ramme, overskrift og ikon laves af kernen. **Et modul vises kun på dashboardet, når administratoren selv slår det til** under *Vis på dashboard* i modulets admin-side (kolonnerne `show_on_dashboard`, `dashboard_size` (`small`, `medium` eller `full`) og `dashboard_order` i tabellen `modules`). Det sker ikke af sig selv ved installationen. Færdig kode til det ligger i `module-template/admin/settings.php`, og alle moduler skal bruge den samme.
- **Admin:** `admin/settings.php` vises under Admin, kun for administratorer.
- **Opgraderinger:** `upgrades/DB_<version>.php` køres automatisk i rækkefølge, når versionen i databasen er lavere. Filen får `$pdo`. Brug `CREATE TABLE IF NOT EXISTS` og ændringer, der tåler at blive kørt to gange. Hver opgradering skrives i tabellen `db_migrations_log`. Selve kernen opgraderes på samme måde (`system/modules/core/upgrades/`), se `OPGRADERING.md`.

## 4. Hooks

Moduler kan registrere funktioner med `add_action('navn', function (...) { ... });`.
Disse hooks bliver i dag faktisk kaldt af kernen:

| Hook | Hvornår |
|---|---|
| `page_load` | Efter login, før siden tegnes |
| `header_scripts` | I `<head>` – til modulets CSS/JS |
| `dashboard_top` | Øverst på dashboardet |
| `footer_info` | I sidens fodlinje |
| `footer_scripts` | Før `</body>` |
| `user_login_sync` | Lige efter et vellykket login (fx hent data). Får brugeren som argument. |

Andre hook-navne (fx `main_menu`, `admin_menu`) kaldes ikke endnu og gør derfor ingenting.

## 5. Database og indstillinger

- Egne tabeller har modulets præfiks: `elbil_`, `growatt_`, `roi_`.
- Modulets indstillinger gemmes i `site_settings` med nøglen som præfiks: `<key>_<navn>`.
- **Hemmeligheder** (API-nøgler, adgangskoder, cookies) gemmes i databasen, aldrig i filer i modulet.
- Brug altid prepared statements (`$pdo->prepare()`), og `htmlspecialchars()` på alt, der skrives til siden.
- Skriv aldrig personlige standardværdier (adresser, priser, datoer) ind i koden. Brug neutrale standarder.

## 6. Sikkerhed

**Sikkerhedstoken (CSRF).** Alle formularer og links, der ændrer noget (gem, slet, aktivér osv.), skal sende kernens sikkerhedstoken med. Ellers kan en fremmed side få administratorens browser til at udløse handlingen. Funktionerne ligger i `inc/csrf.php`:

| Funktion | Bruges til |
|---|---|
| `csrf_field()` | Skjult felt i en formular: `<?= csrf_field() ?>` |
| `csrf_token()` | Tokenet som tekst, fx i et link: `&csrf=<?= csrf_token() ?>` |
| `csrf_check($værdi)` | Sand, hvis tokenet er gyldigt: `csrf_check($_POST['csrf'] ?? '')` eller `csrf_check($_GET['csrf'] ?? '')` |

- Kontrollér tokenet **før** noget gemmes, ændres eller slettes. Er det ugyldigt, gør du ingenting og viser en fejlbesked.
- Mønstret står færdigt i `module-template/admin/settings.php`, inkl. de linjer, der indlæser `csrf.php`, hvis kernen ikke allerede har gjort det.
- Sider, der kun læser og ikke ændrer noget, behøver ikke token.

**Direkte adgang.** Filer, som kun kernen skal køre (`uninstall.php` og `upgrades/DB_<version>.php`), må ikke kunne åbnes direkte i browseren. Start dem med:

```php
if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(403);
    exit('Adgang nægtet');
}
```

Admin-sider (`admin/settings.php`) starter med at kontrollere, at brugeren er administrator:

```php
if (!isset($user) || $user['role'] !== 'admin') {
    exit('Adgang nægtet');
}
```

## 7. Rettigheder (grupper)

I stedet for at gøre en bruger til administrator kan administratoren lægge brugeren i en **gruppe** under *Admin → Grupper* og sætte kryds ved, hvad gruppen må i de enkelte moduler. En bruger har summen af rettighederne i alle sine grupper. Administratorer må altid alt. Alle godkendte brugere er automatisk med i den indbyggede gruppe *Alle brugere*.

**Sådan melder et modul sine rettigheder** i `module.json`:

```json
"permissions": {
    "view": "Se opskrifter",
    "create": "Oprette opskrifter",
    "edit_own": "Rette egne opskrifter",
    "edit_all": "Rette alles opskrifter",
    "delete": "Slette opskrifter"
}
```

- Rettighedens navn er små bogstaver, tal og `_` (højst 40 tegn). Teksten er det, administratoren ser.
- Brug de samme navne, hvor det passer: `view`, `create`, `edit_own`, `edit_all`, `delete`, `manage`.
- Kernen læser `permissions`, når modulet installeres eller aktiveres, og når administratoren åbner *Grupper*. En rettighed, modulet ikke melder mere, forsvinder fra grupperne, og det samme gælder, når modulet afinstalleres.
- `view` bestemmer, om modulet vises i menuen og på dashboardet, og om siden kan åbnes. Når et modul får `view` første gang, gives den til *Alle brugere*, så ingen mister adgangen af sig selv. Administratoren kan fjerne den bagefter.
- Et modul uden `permissions` er åbent for alle godkendte brugere, som før. Melder et modul rettigheder uden `view`, er det stadig åbent.

**Sådan tjekker et modul en rettighed** (på serveren, i selve siden og i hver handling):

```php
if (!user_can('opskrifter.create')) {
    exit('Du har ikke adgang.');
}

// "Ret egne" kræver, at data har en ejer (fx kolonnen owner_user_id):
$canEdit = user_can('opskrifter.edit_all')
    || (user_can('opskrifter.edit_own') && (int)$recipe['owner_user_id'] === (int)$user['id']);
```

- Det er ikke nok at skjule en knap. Hver handling, der ændrer noget, skal tjekke rettigheden, **og** kræve sikkerhedstoken (afsnit 6).
- `user_can()` bruger den aktuelle bruger (`$user`) og `$pdo` fra siden. Funktionen hører til kernen (`inc/permissions.php`), så modulet må ikke selv indlæse den.
- Modulets **admin-sider** (`admin/settings.php`) er stadig kun for administratorer. Rettigheder gælder modulets egne sider og handlinger.
- Navnet på en rettighed er `<modulnøgle>.<rettighed>`, og store/små bogstaver i modulnøglen er ligegyldige.
- Mangler kernens tabeller (et ældre system, der ikke er opdateret), opfører rettighederne sig som før: alle må se modulerne, og ingen får andre rettigheder end `view`.

## 8. Regler

1. Et modul må ikke inkludere filer fra et andet modul. Brug `requires` og data i databasen.
2. Et modul skal kunne installeres og afinstalleres uden at efterlade tabeller eller indstillinger.
3. Ingen `config.php`-opslag i modulets filer. `$pdo` findes allerede.
4. Ingen backupfiler (`index_2026-03-13.php`), debug-filer eller testdata i modulet. Brug Git.
5. Moduler kører med fulde PHP-rettigheder på serveren. Installér kun moduler, du stoler på.

## 9. Tjekliste for nyt modul

- [ ] Mappen hedder det samme som `key`
- [ ] `module.json` har alle påkrævede felter, og `version` matcher nyeste `DB_x.php`
- [ ] `requires` er en liste
- [ ] Admin-siden har "Vis på dashboard" (kopiér fra skabelonen), hvis modulet har et kort
- [ ] Tabeller og indstillinger har præfiks
- [ ] Ingen hemmeligheder i filerne
- [ ] Alle formularer og handlingslinks sender sikkerhedstokenet med, og det kontrolleres, før noget ændres
- [ ] `uninstall.php` og `upgrades/` afviser direkte adgang
- [ ] Rettigheder er meldt i `module.json` (`permissions`), og hver side og handling tjekker dem med `user_can()`
- [ ] `uninstall.php` fjerner det, modulet har oprettet
- [ ] Testet: installér, brug, opgradér, afinstallér
