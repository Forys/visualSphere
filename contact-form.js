(() => {
  const language = document.documentElement.lang === 'en' ? 'en' : 'pl';
  const messages = language === 'en'
    ? {
      sending: 'Sending…',
      sent: 'Thank you. Your message has been accepted for delivery.',
      captcha: 'We could not verify your enquiry. Please try again or email info@visualsphere.eu.',
      invalid: 'Check the form details and try again.',
      unavailable: 'The form is temporarily unavailable. Please email info@visualsphere.eu.',
    }
    : {
      sending: 'Wysyłanie…',
      sent: 'Dziękujemy. Wiadomość została przyjęta do wysyłki.',
      captcha: 'Nie udało się potwierdzić zgłoszenia. Spróbuj ponownie lub napisz na info@visualsphere.eu.',
      invalid: 'Sprawdź dane w formularzu i spróbuj ponownie.',
      unavailable: 'Formularz jest chwilowo niedostępny. Napisz na info@visualsphere.eu.',
    };

  const forms = document.querySelectorAll('form[data-contact-mail]');
  if (!forms.length) return;

  function withTimeout(promise) {
    let timer;
    const timeout = new Promise((resolve, reject) => {
      timer = setTimeout(() => reject(new Error('reCAPTCHA timed out')), 10000);
    });
    return Promise.race([promise, timeout]).finally(() => clearTimeout(timer));
  }

  let captchaSetup;
  function loadCaptcha() {
    if (!captchaSetup) {
      captchaSetup = fetch(forms[0].action, {signal: AbortSignal.timeout(10000)})
        .then(async response => {
          if (!response.ok) throw new Error('CAPTCHA configuration unavailable');
          const {siteKey} = await response.json();
          if (!siteKey) throw new Error('Missing CAPTCHA site key');

          const script = document.createElement('script');
          const ready = new Promise((resolve, reject) => {
            script.src = 'https://www.google.com/recaptcha/api.js?render='
              + encodeURIComponent(siteKey) + '&hl=' + language;
            script.async = true;
            script.onload = () => {
              if (!window.grecaptcha) {
                reject(new Error('Could not initialize reCAPTCHA'));
                return;
              }
              window.grecaptcha.ready(resolve);
            };
            script.onerror = () => reject(new Error('Could not load reCAPTCHA'));
            document.head.append(script);
          });

          try {
            await withTimeout(ready);
            return siteKey;
          } catch (error) {
            script.remove();
            throw error;
          }
        })
        .catch(error => {
          captchaSetup = undefined;
          throw error;
        });
    }
    return captchaSetup;
  }

  // Load the library on the contact page and request a fresh token for each submission.
  loadCaptcha().catch(() => {});

  for (const form of forms) {
    const status = form.querySelector('.send-status');
    let sending = false;

    form.addEventListener('submit', async event => {
      if (event.defaultPrevented) return;
      event.preventDefault();
      if (sending) return;

      sending = true;
      const button = event.submitter || form.querySelector('button[type="submit"]');
      const back = form.querySelector('#back');
      button.disabled = true;
      if (back) back.disabled = true;
      status.textContent = messages.sending;
      try {
        const data = new FormData(form);
        const siteKey = await loadCaptcha();
        const action = 'visualsphere_' + data.get('type');
        const token = await withTimeout(window.grecaptcha.execute(siteKey, {action}));
        data.set('g-recaptcha-response', token);
        const response = await fetch(form.action, {
          method: 'POST',
          body: new URLSearchParams(data),
          signal: AbortSignal.timeout(15000),
        });
        const result = await response.json();
        if (response.ok && result.ok) {
          status.textContent = messages.sent;
          if (form.id === 'quickContact') form.reset();
        } else {
          status.textContent = messages[result.error] || messages.unavailable;
        }
      } catch {
        status.textContent = messages.unavailable;
      } finally {
        sending = false;
        button.disabled = false;
        if (back) back.disabled = false;
      }
    });
  }
})();
