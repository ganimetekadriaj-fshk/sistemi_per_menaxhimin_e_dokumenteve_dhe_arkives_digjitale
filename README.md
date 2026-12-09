# SISTEMI PËR MENAXHIMIN E DOKUMENTEVE DHE ARKIVËS DIGJITALE

**Universiteti:** Universiteti "Ukshin Hoti" – Prizren  
**Fakulteti:** Fakulteti i Shkencave Kompjuterike  
**Programi:** Dizajnimi i Softuerëve  
**Lënda:** Projekt – Praktikë Profesionale  
**Semestri:** V

---

## 1. Përshkrimi i projektit

Sistemi për Menaxhimin e Dokumenteve dhe Arkivës Digjitale është një aplikacion web i zhvilluar për regjistrimin, organizimin, menaxhimin dhe arkivimin elektronik të dokumenteve.

Qëllimi i këtij projekti është të ofrojë një platformë të centralizuar ku përdoruesit mund të regjistrojnë, kërkojnë, shfletojnë dhe menaxhojnë dokumentet në mënyrë të strukturuar dhe të sigurt.

Sistemi mundëson menaxhimin e dokumenteve përmes kategorive, numrit të protokollit, versionit dhe statusit, si dhe mbështet ngarkimin e fotografive dhe skanimeve të dokumenteve.

Aplikacioni përmban dy role kryesore: Administrator dhe Përdorues.

## 2. Teknologjitë e përdorura

Projekti është zhvilluar duke përdorur teknologjitë:

- **PHP** – për zhvillimin e logjikës së aplikacionit.
- **PDO** – për komunikimin e sigurt me databazën.
- **MySQL** – për ruajtjen dhe menaxhimin e të dhënave.
- **HTML5** – për strukturën e ndërfaqes.
- **CSS3** – për dizajnin dhe stilizimin vizual.
- **JavaScript** – për elementet interaktive.
- **SVG** – për ikonat dhe elementet grafike.
- **XAMPP** – për ekzekutimin lokal të aplikacionit.
- **Git dhe GitHub** – për menaxhimin e versioneve të projektit.

## 3. Arkitektura e sistemit

Aplikacioni përdor arkitekturën klient-server dhe organizohet në tri pjesë kryesore:

1. **Frontend:** HTML, CSS dhe JavaScript për ndërfaqen e përdoruesit.
2. **Backend:** PHP për përpunimin e kërkesave, autentikimin dhe logjikën e aplikacionit.
3. **Databaza:** MySQL për ruajtjen e përdoruesve, kategorive, dokumenteve dhe preferencave.

PDO përdoret për komunikimin ndërmjet PHP dhe MySQL përmes pyetjeve të parametrizuara.

## 4. Funksionalitetet kryesore

### 4.1. Administratori

Administratori ka mundësi të:

- Kyçet dhe të dalë nga sistemi.
- Shikojë panelin administrativ dhe statistikat.
- Menaxhojë të gjithë dokumentet.
- Shtojë, ndryshojë, arkivojë dhe fshijë dokumente.
- Menaxhojë përdoruesit dhe rolet.
- Shikojë dokumentet e arkivuara.
- Kontrollojë aktivitetet dhe kërkesat e kontaktit.
- Menaxhojë kategoritë dhe të dhënat e sistemit.

### 4.2. Përdoruesi

Përdoruesi i regjistruar ka mundësi të:

- Regjistrohet dhe të kyçet në sistem.
- Regjistrojë dokumente të reja.
- Ngarkojë fotografi dhe skanime të dokumenteve.
- Shikojë dokumentet e veta.
- Kërkojë dhe filtrojë dokumentet.
- Arkivojë ose fshijë dokumentet e veta sipas autorizimit.
- Menaxhojë dokumentet e preferuara.
- Shfletojë regjistrin e dokumenteve.

## 5. Databaza

Emri i databazës:

`arkiva_digjitale_db`

Databaza përmban katër tabela kryesore:

| Tabela | Përshkrimi |
|---|---|
| users | Të dhënat e përdoruesve dhe rolet |
| kategorite | Kategoritë dhe kodet e tyre |
| dokumentet | Informacionet dhe metadata e dokumenteve |
| te_preferuara_dok | Dokumentet e preferuara të përdoruesve |

Relacionet ndërmjet tabelave realizohen përmes çelësave primarë dhe të huaj.

## 6. Menaxhimi i dokumenteve dhe skedarëve

Dokumentet regjistrohen me informacione të strukturuara si:

- Titulli i dokumentit.
- Numri unik i protokollit.
- Kategoria.
- Versioni.
- Statusi.
- Përshkrimi.
- Data e regjistrimit.
- Fotografia ose skanimi.

Fotografitë dhe skanimet ruhen në folderin `uploads/`, ndërsa rruga e tyre relative ruhet në databazë përmes kolonës `foto_path`.

Formatet e mbështetura të imazheve janë JPG, PNG dhe WEBP, me madhësi maksimale të përcaktuar prej 5 MB.

## 7. Siguria e sistemit

Në aplikacion janë zbatuar mekanizma të sigurisë:

- Kontrolli i autentikimit dhe autorizimit sipas roleve (RBAC).
- Menaxhimi i sesioneve të përdoruesve.
- PDO Prepared Statements për parandalimin e SQL Injection.
- Token-at CSRF për mbrojtjen e formularëve.
- Validimi i të dhënave hyrëse.
- Kontrolli i formatit dhe madhësisë së skedarëve të ngarkuar.
- Ruajtja e sigurt e fjalëkalimeve përmes hashimit.

## 8. Struktura e projektit

Projekti përmban modulet kryesore:

- `config.php` – konfigurimi dhe lidhja me databazën.
- `auth_guard.php` – kontrolli i autentikimit dhe autorizimit.
- `login.php` – kyçja e përdoruesve.
- `register.php` – regjistrimi i përdoruesve.
- `logout.php` – dalja nga sistemi.
- `user_dashboard.php` – paneli i përdoruesit.
- `admin_dashboard.php` – paneli i administratorit.
- `katalogu.php` – regjistri dhe kërkimi i dokumenteve.
- `archive.php` – menaxhimi i arkivit.
- `history.php` – historiku i aktiviteteve.
- `users.php` – menaxhimi i përdoruesve.
- `upload_document.php` – ngarkimi i dokumenteve.
- `style.css` – dizajni dhe stilet vizuale.
- `uploads/` – ruajtja e fotografive dhe skanimeve.

## 9. Dizajni i ndërfaqes

Ndërfaqja e aplikacionit përdor temën vizuale **Aurora Electric Violet / Hyper Cyan / Magenta**.

Dizajni përfshin:

- Ndërfaqe moderne me stil neon.
- Panel administrativ dhe panel përdoruesi.
- Kartela statistikore.
- Tabela dhe kartela për dokumentet.
- Elemente vizuale interaktive.
- Ikona dhe ilustrime SVG.
- Ngjyra dhe elemente të unifikuara në modulet e aplikacionit.

## 10. Instalimi dhe ekzekutimi

Për ekzekutimin e projektit në një kompjuter lokal nevojitet XAMPP.

**Hapat e instalimit:**

1. Instaloni XAMPP.
2. Hapni XAMPP Control Panel.
3. Aktivizoni Apache dhe MySQL.
4. Kopjoni folderin `arkiva_digjitale` në direktorinë:

   `C:\xampp\htdocs\`

5. Hapni phpMyAdmin përmes:

   `http://localhost/phpmyadmin`

6. Krijoni databazën me emrin:

   `arkiva_digjitale_db`

7. Importoni skedarin SQL të databazës, pasi të jetë përfshirë në projekt.
8. Kontrolloni konfigurimin e lidhjes me MySQL në `config.php`.
9. Hapni shfletuesin dhe vizitoni:

   `http://localhost/arkiva_digjitale/`

Pas përfundimit të këtyre hapave, aplikacioni mund të përdoret në ambientin lokal.

## 11. Testimi

Testimi i sistemit përfshin verifikimin e funksionaliteteve kryesore:

- Kyçjen dhe autorizimin sipas roleve.
- Regjistrimin e përdoruesve.
- Regjistrimin e dokumenteve.
- Ngarkimin e fotografive dhe skanimeve.
- Kërkimin dhe filtrimin e dokumenteve.
- Arkivimin dhe menaxhimin e dokumenteve.
- Administrimin e përdoruesve.
- Menaxhimin e dokumenteve të preferuara.

Testet duhet të realizohen në mjedisin XAMPP për të verifikuar funksionimin e aplikacionit dhe integrimin me databazën.

## 12. Përfundim

Sistemi për Menaxhimin e Dokumenteve dhe Arkivës Digjitale synon të ofrojë një zgjidhje moderne për digjitalizimin dhe menaxhimin e dokumentacionit.

Përmes përdorimit të PHP, PDO dhe MySQL, aplikacioni mundëson organizimin e dokumenteve, menaxhimin e përdoruesve, kategorizimin, kërkimin dhe arkivimin e të dhënave.

Projekti përfaqëson një zgjidhje praktike të zhvilluar në kuadër të lëndës Projekt – Praktikë Profesionale.

---

**Institucioni:** Universiteti "Ukshin Hoti" – Prizren  
**Fakulteti:** Fakulteti i Shkencave Kompjuterike  
**Programi:** Dizajnimi i Softuerëve  
**Semestri:** V  
**Viti akademik:** 2026/2027