# SerwerSMS.pl — kanał SMS dla Mautica 5/6

Plugin dodaje do Mautica dostawcę SMS **SerwerSMS.pl** (HTTPS API v2). Po włączeniu działają zwykłe funkcje SMS Mautica: wiadomości tekstowe (Kanały → Wiadomości SMS), akcja kampanii „Wyślij wiadomość tekstową”, wysyłka do segmentu.

- Token API trzymany w zaszyfrowanych kluczach integracji.
- Nadawca (zatwierdzony w panelu SerwerSMS); bez nadawcy SerwerSMS wysyła SMS ECO.
- Opcja polskich znaków (UTF, 70 znaków na część, wymaga nadawcy) albo automatyczna zamiana ą→a, ł→l itd.
- Tryb testowy: SerwerSMS sprawdza żądanie, ale nic nie wysyła i nie pobiera opłat.
- Numery normalizowane do E.164; 9-cyfrowe bez kierunkowego traktowane jako polskie (+48).
- Błędy API (np. `SerwerSMS 1012: Nieprawidłowy token API`) trafiają do statystyki wysyłki w Mauticu i do logu.
- Własna pozycja menu „Wiadomości SMS” (wbudowana pokazuje się tylko przy Twilio).

Wymagania: Mautic 5.x lub 6.x, PHP z rozszerzeniem cURL. Plugin nie tworzy tabel.

## Instalacja

W katalogu głównym Mautica (tam, gdzie są `app/`, `plugins/`, `bin/`):

```bash
cd plugins
git clone https://github.com/ziemowit-gil/mautic-serwersms.git MauticSerwerSmsBundle
cd ..
php bin/console cache:clear
php bin/console mautic:plugins:reload
```

Nazwa katalogu musi brzmieć dokładnie `MauticSerwerSmsBundle`. Pliki muszą być czytelne dla serwera WWW (`644`, katalogi `755`).

Przez Composer:

```bash
composer config repositories.serwersms vcs https://github.com/ziemowit-gil/mautic-serwersms.git
composer require ziemowit-gil/mautic-serwersms-bundle:dev-main
php bin/console cache:clear
php bin/console mautic:plugins:reload
```

## Konfiguracja

1. **Token w SerwerSMS:** Panel Klienta → Ustawienia interfejsów → HTTPS API → Tokeny API → utwórz token.
2. **Nadawca (opcjonalnie):** dodaj i poczekaj na zatwierdzenie nazwy nadawcy w panelu SerwerSMS.
3. **Mautic:** Ustawienia (zębatka) → Wtyczki → **SerwerSMS.pl**:
   - zakładka „Włączone/Autoryzacja”: *Opublikowana* = Tak, wklej **Token API**;
   - zakładka „Funkcje”: nadawca, polskie znaki, zamiana znaków, tryb testowy, limit częstotliwości.
4. **Mautic:** Ustawienia → Konfiguracja → Ustawienia wiadomości tekstowych — włącz SMS i jako transport wybierz **SerwerSMS.pl** (gdy jest jedynym włączonym dostawcą, Mautic i tak użyje go automatycznie).
5. Kontakt musi mieć numer w polu *Telefon komórkowy* (albo *Telefon*).
6. Na start zostaw **Tryb testowy = Tak**, wyślij SMS do siebie z karty kontaktu, sprawdź w statystykach, że nie ma błędu, potem wyłącz tryb testowy.

Konto demonstracyjne SerwerSMS do prób (nic nie wysyła): token `640b619be1beec5cfa49e39cad084d9c`.

## Aktualizacja

```bash
cd plugins/MauticSerwerSmsBundle && git pull && cd ../..
php bin/console cache:clear
```

## Odinstalowanie

Wyłącz integrację w Ustawienia → Wtyczki, usuń katalog `plugins/MauticSerwerSmsBundle`, potem `cache:clear` i `mautic:plugins:reload`.

## Czego jeszcze nie ma

Raportów doręczeń (DLR) i odpowiedzi SMS. Status w Mauticu oznacza „przyjęte przez SerwerSMS”, a nie „doręczone”; raporty doręczeń są w panelu SerwerSMS.
