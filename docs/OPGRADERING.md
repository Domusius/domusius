# Opgradering af Domusius

Kernen opgraderes på samme måde som et modul. Kernen er selv et modul (`core`), og dens version er den, der står som *Kerne-system* under **Admin → Moduler**.

## Sådan virker det

- Databaseændringer ligger i `system/modules/core/upgrades/DB_<version>.php`, fx `DB_0.01.php`.
- Første gang en side vises, efter at filerne er kopieret ind, kører kernen **automatisk** alle opgraderingsfiler med en højere version end den, databasen har, i rækkefølge. Bagefter sættes versionen.
- Hver opgradering skrives i tabellen `db_migrations_log` (fra- og tilversion, fil, om det lykkedes, og en fejlbesked).
- Fejler en opgradering, ændres versionen ikke, og den prøves igen ved næste sideindlæsning. Fejlen stopper ikke de øvrige moduler.
- En opgraderingsfil må kun **tilføje** (nye tabeller, nye kolonner, nye rækker) og skal kunne køres flere gange uden skade (`CREATE TABLE IF NOT EXISTS` osv.). Så virker de gamle filer stadig, hvis man må rulle tilbage.
- Nye systemer: `install/DB/setup_db.sql` indeholder altid den nyeste struktur og lægger kernen ind på den nyeste version. Opgraderingsfilerne kører derfor ikke ved en ny installation.

## Sådan opgraderer du et system

1. **Tag en backup af databasen.** (Fx fra phpMyAdmin eller DSM.)
2. **Lav en commit** af det, du har nu, så du kan gå tilbage.
3. Pak opgraderingens zip-fil ud i systemets rodmappe, og vælg at **erstatte filerne**. Stierne i zip-filen er de samme som i repoet.
4. Åbn siden. Opgraderingen kører automatisk.
5. Tjek **Admin → Moduler**: *Kerne-system* skal stå på den nye version. Tjek de nye funktioner.
6. Står versionen uændret, så se loggen: `SELECT * FROM db_migrations_log ORDER BY id DESC;`

**Gå tilbage:** gendan filerne fra Git. De nye tabeller kan blive stående, for den gamle kode bruger dem ikke.

## Sådan laver man en ny opgradering (til udvikleren)

1. Skriv `system/modules/core/upgrades/DB_<ny version>.php` (se `DB_0.01.php`). Start med afvisning af direkte adgang.
2. Opdatér `install/DB/setup_db.sql`, så nye systemer får samme struktur, og så kernens række i `modules` starter på den nye version.
3. Skriv en note i `docs/opgraderinger/<version>-<navn>.md`.
4. Test to veje: opgradering af et **gammelt** system (databasen på forrige version), og en **ny** installation. Test også, at en fejl i opgraderingen ikke vælter siden.
5. Pak de ændrede filer med de samme stier som i repoet.

Moduler opgraderes på samme måde med `upgrades/DB_<version>.php` i modulet (se `MODULE-STANDARD.md`).
