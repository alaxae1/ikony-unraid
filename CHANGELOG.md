# Changelog

Format oparty na [Keep a Changelog](https://keepachangelog.com/pl/1.1.0/), wersjonowanie [SemVer](https://semver.org/lang/pl/).

## [1.2.3] - 2026-12-01

### Naprawiono
- Nowa instalacja zapisywała w `ikony.cfg` stare domyślne źródła (z walkxcode, które dziś jest kopią homarr). Teraz zapisuje `homarr,selfhst` oraz ustawienia z 1.2.0 (`AUTO_FILL`, `AUTO_REPAIR`, `ALLOW_LAN_URLS`). Istniejące konfiguracje nie są zmieniane.
- Komunikat po instalacji i opis wtyczki wskazywały starą zakładkę „Docker → Ikony” zamiast Settings → User Utilities → Ikony.
- Kod w `src/` odpowiada teraz paczce (w repozytorium był jeszcze kod 1.2.1 przy paczce 1.2.2).

## [1.2.2] - 2026-12-01

### Naprawiono
- Wyszukiwanie, wgrywanie ikon, zapis ustawień i inne akcje zawieszały się („Zapisywanie ikony…”) na Unraid 7.4: żądanie wysłane jako formularz multipart utykało w sprawdzaniu logowania nginx (504). Wtyczka wysyła dane jako JSON z tokenem CSRF w nagłówku `X-CSRF-Token`.
- Wgrywane pliki są wysyłane jako data URL; serwer rozpoznaje format po zawartości (także plik bez typu MIME).

## [1.2.1] - 2026-12-01

### Naprawiono
- Gdy serwer nie mógł rozwiązać nazwy hosta (brak DNS lub internetu), pobieranie kończyło się mylącym błędem „Adres wskazuje na zarezerwowany lub lokalny adres serwera – zablokowano” zamiast błędu sieci. Przez to nie włączało się pobieranie przez przeglądarkę, a Diagnostyka zwracała błąd zamiast raportu.

## [1.2.0] - 2026-12-01

### Dodano
- Automatyczne ikony: kontener bez żadnej ikony dostaje ją sam (etykieta `net.unraid.docker.icon`, potem znacznik `<Icon>` z szablonu, potem katalogi ikon, tylko przy dokładnym dopasowaniu nazwy). Nie zmienia szablonów XML ani kontenerów, które mają ikonę. Wyłączane w Ustawieniach („Automatyczne ikony”).
- Naprawa uszkodzonych plików ikon w cache Unraid (SVG, JPEG lub strona HTML zapisane jako PNG), rozpoznawanych po zawartości. Przycisk „Napraw” w zakładce Kontenery.
- `cli.php`: polecenia `prewarm`, `repair`, `autofill`, `maintain` (uruchamiane przez `restore_icons.sh`).

### Naprawiono
- Złe ikony przy własnych obrazach (np. `unraid-caddy-porkbun` dostawał logo Unraid). Ścisłe dopasowanie nazw: obraz, usługa Compose, nazwa kontenera.

### Zmieniono
- Indeksy katalogów pobierane równolegle, po dobie sprawdzane warunkowo (ETag, 304) i ładowane do RAM przy starcie systemu.
- Bezpieczeństwo: adresy z etykiet i szablonów tylko publiczne, każde przekierowanie sprawdzane, adresy zarezerwowane (loopback, metadane chmury) zawsze blokowane, połączenie przypięte do sprawdzonego IP.
- Źródło walkxcode (dziś identyczne z homarr) nie jest już domyślne. Konfiguracja na pendrive nie wymaga migracji.

## [1.1.1] - 2026-12-01

### Naprawiono
- Wyszukiwanie ikon nie wisi już bez końca na szkieletach kafelków, gdy serwer Unraid nie ma działającego połączenia z internetem (zapora, martwe IPv6, niedziałające proxy):
  - serwer ma łączny limit czasu (wyszukiwanie 20 s, pobranie ikony 25 s) i krótszy limit połączenia (6 s); ponowienie z IPv4 tylko przy szybkich błędach, nie po pełnym przekroczeniu czasu,
  - host, który przed chwilą zawiódł, jest przez 90 s pomijany od razu, zamiast za każdym razem czekać na timeout,
  - przeglądarka czeka najwyżej 30 s, a potem sama pobiera indeksy ikon i przekazuje je serwerowi; również przy błędzie serwera (np. HTTP 504),
  - podczas pierwszego wyszukiwania widać komunikat, że pobierane są indeksy; przy błędzie jest jasna informacja i podpowiedź.
- Przyciski w oknie zmiany ikony (zakładki, „X”) i na stronie wtyczki nie są już przemalowywane przez style Unraid 7 (czarne tło, ramki, kolor po najechaniu, wygląd wyłączonych przycisków).
- Wyszukiwanie nie jest już uruchamiane dwa razy przy otwarciu okna.
- Uszkodzone miniatury w wynikach wyszukiwania są poprawnie ukrywane.

### Dodano
- Test `tests/blackhole_test.sh` symulujący serwer bez internetu (połączenie przyjmowane, brak odpowiedzi).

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
