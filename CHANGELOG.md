# Changelog

Format oparty na [Keep a Changelog](https://keepachangelog.com/pl/1.1.0/), wersjonowanie [SemVer](https://semver.org/lang/pl/).

## [1.1.0] - 2026-12-01

### Zmieniono
- Strona wtyczki nie jest już częścią zakładki Docker: przeniesiona do **Settings → User Utilities → Ikony** (po instalacji przycisk w Plugins prowadzi bezpośrednio do niej).
- Ustawienia nie są już w okienku modalnym, tylko na osobnej, pełnej zakładce: sekcje, przełączniki, wskaźnik niezapisanych zmian, „Cofnij”, „Ustawienia domyślne”, statystyki zajętości pendrive'a.

### Naprawiono
- Pobieranie ikon na serwerach, gdzie wcześniej nie działało:
  - używany jest proxy skonfigurowany w Unraid (`proxy.ini`) również dla HTTPS,
  - przy błędzie sieci pobieranie jest ponawiane z wymuszonym IPv4 i jawnym pakietem certyfikatów CA (częsta przyczyna: niedziałające IPv6),
  - indeksy i pliki ikon mają serwer zapasowy (GitHub ↔ jsDelivr),
  - gdy serwer w ogóle nie ma internetu, indeksy i ikony pobiera przeglądarka i przesyła je do serwera.
- Komunikaty błędów pobierania zawierają nazwę hosta i trafiają do logu systemowego (`ikony`).

### Dodano
- Zakładka **Diagnostyka**: PHP/cURL/GD, dostęp do Dockera, prawa zapisu, proxy, certyfikaty, DNS, test HTTPS GitHub/jsDelivr, dostęp przeglądarki; przycisk „Kopiuj raport”.
- „Przywróć wszystkie domyślne ikony” (z potwierdzeniem) i „Wyczyść cache wyszukiwarki”.

## [1.0.0] - 2026-12-01

### Dodano
- Zakładka **Docker → Ikony** (strona Dynamix) z listą wszystkich kontenerów (kafelki/lista, filtr, typy Native/Compose/Inny, status uruchomienia).
- Wykrywanie kontenerów przez Docker Engine API (gniazdo unix) z fallbackiem na `docker ps -a`.
- Zmiana ikony na trzy sposoby: wyszukiwarka (homarr-labs/dashboard-icons, selfh.st/icons, walkxcode/dashboard-icons), adres URL, upload z dysku / schowka.
- Konwersja do kwadratowego PNG 128/256/512 px z przezroczystością (PHP GD); SVG przez Imagick, rsvg-convert lub w przeglądarce.
- Podmiana znacznika `<Icon>` w szablonach dockerMan (z kopią zapasową i walidacją XML).
- Wstrzykiwanie ikon do cache Unraid (RAM, `/var/lib/docker/unraid/images`, `docker.json`) dla kontenerów Compose i innych.
- Skrypt `restore_icons.sh` uruchamiany przez eventy `docker_started` i `started` oraz cron.
- Przywracanie domyślnej ikony z kopii oryginału i oryginalnego `<Icon>`.
- Ustawienia: rozmiar ikon, tryb `<Icon>`, źródła wyszukiwania, CDN, liczba wyników, okresowa kontrola cache.
- Ochrona CSRF, walidacja danych, limity rozmiaru, komunikaty błędów po polsku.
- `build.sh`, testy jednostkowe/API, serwer deweloperski.
