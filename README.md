# Ikony – menedżer ikon kontenerów dla Unraid

Wtyczka Unraid (`ikony`) do wygodnej zmiany ikon **wszystkich** kontenerów Dockera:
natywnych (szablony dockerMan), uruchomionych przez **Docker Compose** (np. Compose Manager)
oraz utworzonych poza Unraid (Portainer, CLI). Ikony są widoczne w zakładce *Docker*
i na *Dashboardzie* i nie znikają po restarcie kontenera, usługi Docker ani serwera.

Strona: **Settings → User Utilities → Ikony** (zakładki: Kontenery, Ustawienia, Diagnostyka)

| Funkcja | Opis |
|---|---|
| Wykrywanie | Wszystkie kontenery (uruchomione i zatrzymane) przez Docker Engine API (gniazdo unix), fallback `docker ps -a`. Typ: **Native** / **Compose** / **Inny**. |
| Wyszukiwarka | Lokalne przeszukiwanie indeksów [homarr-labs/dashboard-icons](https://github.com/homarr-labs/dashboard-icons), [selfh.st/icons](https://github.com/selfhst/icons) i [walkxcode/dashboard-icons](https://github.com/walkxcode/dashboard-icons) (archiwum, domyślnie wyłączone). Kliknięcie ikony = zastosowanie. |
| Z adresu URL | Serwer pobiera plik (PNG, JPG, GIF, WEBP, BMP, SVG; maks. 5 MB), weryfikuje go i skaluje. |
| Z dysku | Przeciągnij i upuść, wybór pliku lub wklejenie obrazu ze schowka (Ctrl/⌘+V). |
| Konwersja | Kwadratowy PNG 128/256/512 px z przezroczystością (PHP GD). SVG: Imagick/rsvg-convert, a gdy ich brak (standard na Unraid) – rasteryzacja w przeglądarce. |
| Przywracanie | „Przywróć” odtwarza oryginalną ikonę z kopii oraz oryginalny znacznik `<Icon>` w szablonie. |
| Trwałość | Kopia na pendrive + automatyczne wstrzykiwanie do cache Unraid (eventy `docker_started`, `started`, cron). |
| Bezpieczeństwo | Token `csrf_token` przy każdym POST, walidacja nazw, typów i rozmiarów plików, tylko `http/https`, zapisy atomowe, kopie szablonów. |

## Architektura – jak działa trwałość ikon

Unraid (`dynamix.docker.manager/include/DockerClient.php`) wyświetla ikonę według takiej kolejności:

1. `docker.json` → `icon` wskazuje plik w RAM: `/usr/local/emhttp/state/plugins/dynamix.docker.manager/images/<nazwa>-icon.png`
2. gdy pliku w RAM brak – kopiuje go z cache trwałego `/var/lib/docker/unraid/images/<nazwa>-icon.png` (wewnątrz `docker.img`),
3. dopiero gdy brak obu – pobiera adres z `<Icon>` szablonu XML albo z etykiety `net.unraid.docker.icon`.

Wtyczka wykorzystuje ten mechanizm zamiast z nim walczyć:

* **Kopia główna** każdej ikony trafia na pendrive: `/boot/config/plugins/ikony/icons/<nazwa>.png`.
* Ikona jest **wstrzykiwana** do obu cache (RAM i `/var/lib/docker/unraid/images/`, a także do starego
  `/boot/config/plugins/dockerMan/images/`, jeśli istnieje) i wpisywana do `docker.json` – zmiana jest widoczna od razu,
  a Unraid dokłada do adresu `?<mtime>`, więc przeglądarka nie pokaże starej wersji.
* **Kontenery natywne**: dodatkowo bezpiecznie podmieniany jest tylko znacznik `<Icon>` w
  `/boot/config/plugins/dockerMan/templates-user/my-<nazwa>.xml` (reszta pliku bajt w bajt bez zmian, zapis atomowy,
  walidacja XML przed i po, jednorazowa kopia w `/boot/config/plugins/ikony/backup/templates/`). Dzięki temu ikona przetrwa
  edycję, aktualizację i ponowne utworzenie kontenera. Wartość `<Icon>`: adres źródłowy, gdy to PNG z sieci, w przeciwnym
  razie `file:///boot/config/plugins/ikony/icons/<nazwa>.png` (Unraid pobiera ją przez cURL, który obsługuje `file://`).
* **Docker Compose / inne**: Unraid nie ma dla nich szablonu, a etykiety `net.unraid.docker.icon` nie da się zmienić bez
  odtworzenia kontenera. Dlatego wtyczka nie modyfikuje plików compose – utrzymuje ikonę w cache. Compose Manager
  przy `up`/`down` nie usuwa cache ikon, a po restarcie serwera, odtworzeniu `docker.img` lub ponownym utworzeniu kontenera
  skrypt `restore_icons.sh` przywraca ikony z pendrive:
  * event `docker_started` (start usługi Docker),
  * event `started` (koniec startu macierzy, po autostarcie Compose Managera),
  * cron co 10–60 min (konfigurowalny; porównuje sumy kontrolne, więc praktycznie nie obciąża systemu),
  * przy otwarciu zakładki Ikony (ostrzeżenie + przycisk „Napraw teraz”) i przycisk „Synchronizuj”.
* Przed pierwszą zmianą zapisywana jest kopia oryginalnej ikony (`/boot/config/plugins/ikony/originals/`), co pozwala
  przywrócić ją bez internetu.

### Pobieranie ikon i brak internetu na serwerze

Serwer pobiera pliki przez cURL z proxy z Unraid (`proxy.ini`). Przy błędzie sieci ponawia próbę z wymuszonym IPv4
i jawnym pakietem CA, a potem próbuje drugiego serwera (GitHub ↔ jsDelivr). Jeśli serwer nie ma internetu wcale,
przeglądarka pobiera indeks lub ikonę, konwertuje ją na `<canvas>` do PNG i wysyła na serwer.

Żadna operacja nie może „wisieć”: wyszukiwanie po stronie serwera ma łączny limit 20 s (pobranie ikony 25 s),
połączenie 6 s, a host, który właśnie zawiódł, jest przez 90 s pomijany od razu (`/tmp/ikony/netfail.json`).
Przeglądarka czeka na serwer najwyżej 30 s (pobranie ikony 35 s) i wtedy sama przejmuje pobieranie. Przycisk
„Odśwież indeksy” i Diagnostyka zawsze próbują od nowa. Zakładka **Diagnostyka**
pokazuje, co dokładnie blokuje pobieranie (DNS, certyfikaty, proxy, zapora), a „Kopiuj raport” ułatwia zgłoszenie problemu.

### Wyszukiwarka

Każda kolekcja publikuje indeks w swoim repozytorium (`tree.json` / `index.json`). Wtyczka pobiera go z
`raw.githubusercontent.com` raz na 24 h, zapisuje w RAM (`/tmp/ikony/`) i dopasowuje nazwy lokalnie (dokładne
dopasowanie, prefiks, fragment, tagi selfh.st, podobieństwo). Wyszukiwanie nie zużywa limitów API GitHuba, a bez
internetu działa na ostatnim zapisanym indeksie. Podglądy i pobieranie: GitHub lub jsDelivr CDN (do wyboru).
Wyszukiwanie startuje z nazwy aplikacji wziętej z obrazu (np. `lscr.io/linuxserver/plex:latest` → `plex`).

## Struktura

```
ikony.plg                                   plik instalacyjny wtyczki
build.sh                                    budowa paczki .txz + aktualizacja MD5 w .plg
archive/ikony-<wersja>-noarch-1.txz         gotowa paczka
src/usr/local/emhttp/plugins/ikony/
├── Ikony.page                              strona Dynamix (Settings → User Utilities → Ikony)
├── README.md                               opis w zakładce Wtyczki
├── assets/ikony.css, ikony.js              interfejs (vanilla JS, bez zależności zewnętrznych)
├── event/docker_started, event/started     eventy Unraid → przywracanie ikon
├── scripts/restore_icons.sh                przywracanie ikon z pendrive do cache
└── include/
    ├── api.php                             punkt wejścia API (JSON)
    ├── cli.php                             pomocnik CLI dla skryptów
    └── lib/  bootstrap.php Api.php Docker.php Templates.php IconStore.php ImageTools.php Http.php Search.php
tests/                                      testy jednostkowe, API i serwer deweloperski
```

Dane na pendrive (`/boot/config/plugins/ikony/`): `icons/`, `originals/`, `backup/templates/`, `state.json`,
`ikony.cfg`, `ikony.cron`.

## Instalacja

> Przy **prywatnym** repozytorium GitHub Unraid nie pobierze pliku z linku (404) – użyj metody B.

### A. Z adresu URL (zalecane)

1. Unraid → **Plugins → Install Plugin**.
2. Wklej: `https://raw.githubusercontent.com/alaxae1/ikony-unraid/main/ikony.plg`
3. **Install**, następnie otwórz **Settings → User Utilities → Ikony**.

> Repozytorium musi być publiczne, a gałąź `main` musi zawierać `ikony.plg` i `archive/*.txz`. Dla prywatnego
> repozytorium użyj metody B.

### B. Ręcznie (offline / prywatne repozytorium)

1. Skopiuj `archive/ikony-1.1.0-noarch-1.txz` do `/boot/config/plugins/ikony/` (np. przez udział `flash`).
2. Skopiuj `ikony.plg` do `/boot/config/plugins/`.
3. W terminalu Unraid: `plugin install /boot/config/plugins/ikony.plg`
   (instalator użyje paczki z pendrive i sprawdzi jej sumę MD5).

## Aktualizacja

* **Plugins → Check for Updates → Update** (metoda A), albo podmień `.txz` i `.plg` i wykonaj ponownie
  `plugin install /boot/config/plugins/ikony.plg` (metoda B).
* Aktualizacja nie rusza danych w `/boot/config/plugins/ikony/` (ikony, kopie, ustawienia).
* **Powrót do poprzedniej wersji**: zainstaluj `.plg` z poprzedniego tagu/commitu; format danych jest zgodny wstecz.

## Odinstalowanie

**Plugins → ikony → Remove**. Kod, cron i paczka są usuwane, a ikony, ustawienia i kopie szablonów zostają na
pendrive. Ustawione ikony pozostają aktywne w Unraid; jeśli chcesz wrócić do oryginałów, użyj „Przywróć” **przed**
odinstalowaniem. Katalog `/boot/config/plugins/ikony/` można potem usunąć ręcznie.

## Budowa paczki

Na Unraid lub dowolnym Linuksie (GNU tar, xz, opcjonalnie php i xmllint do kontroli):

```bash
git clone https://github.com/alaxae1/ikony-unraid.git && cd ikony-unraid
./build.sh                    # buduje wersję z ikony.plg i wpisuje MD5 do ikony.plg
./build.sh --version 1.1.0    # podnosi wersję (SemVer) w .plg i PHP, potem buduje
```

Przed wydaniem uzupełnij `CHANGELOG.md` i sekcję `<CHANGES>` w `ikony.plg`, zbuduj paczkę i zrób commit
`archive/*.txz` razem z `ikony.plg`.

## Testy i środowisko deweloperskie

```bash
tests/setup_root.sh /tmp/ikony-root                     # atrapa systemu plików Unraid
IKONY_TEST_ROOT=/tmp/ikony-root IKONY_DOCKER_FIXTURE=$PWD/tests/fixtures/containers.json php tests/unit.php
tests/api_test.sh                                       # testy API (OFFLINE=1 pomija testy sieciowe)
tests/blackhole_test.sh                                 # serwer bez internetu („martwe” proxy): brak zawieszeń
IKONY_TEST_ROOT=/tmp/ikony-root IKONY_DOCKER_FIXTURE=$PWD/tests/fixtures/containers.json \
  php -S 127.0.0.1:8099 tests/server.php                # podgląd UI: http://127.0.0.1:8099/?theme=black
```

## Znane ograniczenia

* Kontenery Compose: ikona żyje w cache Unraid, nie w etykiecie. Między usunięciem cache przez Unraid
  (np. usunięcie kontenera z „remove image”) a najbliższym przywróceniem (event/cron) może być widoczna ikona domyślna.
  Kliknięcie „Synchronizuj” naprawia to natychmiast.
* Wersje wtyczki są w SemVer. Starsze wersje menedżera wtyczek Unraid mogą porównywać wersje jako tekst; jeśli przy przejściu np. z
  `1.9.x` na `1.10.0` aktualizacja nie zostanie wykryta, zainstaluj ją ręcznie (Install Plugin).
* Pobieranie z URL nie blokuje adresów w sieci lokalnej (celowo – ikony z własnego serwera). API jest dostępne
  tylko dla zalogowanego administratora Unraid.
* Ikony 512 px są ostrzejsze na ekranach Retina, ale zajmują więcej miejsca na pendrive (zwykle 20–80 KB/szt.).

## Licencje

Kod wtyczki: MIT. Ikony interfejsu: [Lucide](https://lucide.dev) (ISC). Ikony z kolekcji podlegają licencjom
ich autorów (homarr-labs/walkxcode: Apache-2.0, selfh.st: CC BY 4.0; znaki towarowe należą do właścicieli).
