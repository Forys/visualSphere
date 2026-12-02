# visualSphere

## Formularze kontaktowe na OVHcloud

1. Użyj istniejącego klucza Google reCAPTCHA v3 (Score based) dla `visualsphere.eu` lub utwórz nowy klucz tego typu. Potrzebujesz klucza witryny i klucza tajnego obsługującego SiteVerify.
2. Przez SFTP utwórz plik `visualsphere-recaptcha.ini` w katalogu nadrzędnym wobec katalogu strony `visualsphere`. Ten katalog powinien znajdować się poza katalogami publicznymi wszystkich domen. Nigdy nie dodawaj tego pliku do repozytorium.

   ```ini
   site_key = "klucz-witryny"
   secret_key = "klucz-tajny"
   ```

3. Wdróż repozytorium na OVHcloud z PHP 8.2 lub nowszym, rozszerzeniem cURL i włączoną wysyłką z PHP. Endpoint `contact-send.php` odpowiada na GET wyłącznie publicznym kluczem witryny, a przy POST weryfikuje token reCAPTCHA v3, domenę, akcję i wynik (próg 0,5) po stronie serwera i przekazuje e-mail do wysyłki.
4. Wyślij próbne zapytanie i brief na publicznej stronie, a następnie sprawdź dostarczenie obu wiadomości do `info@visualsphere.eu`.
