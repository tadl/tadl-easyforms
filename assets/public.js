(function () {
  'use strict';

  const compare = (actual, operator, expected) => {
    const values = Array.isArray(actual) ? actual.map(String) : [String(actual || '')];
    switch (operator) {
      case 'not_equals': return !values.includes(expected);
      case 'contains': return values.some((value) => value.toLowerCase().includes(expected.toLowerCase()));
      case 'not_contains': return !values.some((value) => value.toLowerCase().includes(expected.toLowerCase()));
      case 'greater_than': return values[0] !== '' && Number(values[0]) > Number(expected);
      case 'less_than': return values[0] !== '' && Number(values[0]) < Number(expected);
      case 'is_empty': return values.length === 1 && values[0].trim() === '';
      case 'not_empty': return !(values.length === 1 && values[0].trim() === '');
      default: return values.includes(expected);
    }
  };

  const valuesFor = (form) => {
    const values = {};
    form.querySelectorAll('[name^="wef_"]:not(:disabled)').forEach((input) => {
      const key = input.name.replace(/^wef_/, '').replace(/\[\]$/, '');
      if (input.type === 'checkbox') {
        values[key] = values[key] || [];
        if (input.checked) values[key].push(input.value);
      } else if (input.type !== 'radio' || input.checked) {
        values[key] = input.value;
      }
    });
    return values;
  };

  const conditionMatches = (condition, values) => {
    const results = (condition.rules || []).map((rule) => compare(values[rule.field], rule.operator, String(rule.value || '')));
    if (!results.length) return true;
    return condition.relation === 'any' ? results.some(Boolean) : results.every(Boolean);
  };

  const updateConditions = (root, config, values) => {
    config.fields.forEach((field) => {
      const wrapper = root.querySelector(`[data-field-key="${CSS.escape(field.key)}"]`);
      if (!wrapper || !field.conditional || !field.conditional.enabled) return;
      const matched = conditionMatches(field.conditional, values);
      const visible = field.conditional.action === 'hide' ? !matched : matched;
      wrapper.hidden = !visible;
      wrapper.querySelectorAll('input, select, textarea').forEach((input) => { input.disabled = !visible; });
    });
  };

  const turnstileScriptURL = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
  let turnstileReady;

  const loadTurnstile = () => {
    if (turnstileReady) return turnstileReady;

    turnstileReady = new Promise((resolve, reject) => {
      const existingScript = document.querySelector(`script[src^="${turnstileScriptURL}"]`);
      const script = existingScript || document.createElement('script');
      const cleanup = () => {
        window.clearTimeout(timeout);
        script.removeEventListener('load', loaded);
        script.removeEventListener('error', failed);
      };
      const failed = () => {
        cleanup();
        if (!existingScript) script.remove();
        reject(new Error('Turnstile script unavailable.'));
      };
      const loaded = () => {
        const api = window.turnstile;
        if (!api || typeof api.render !== 'function') {
          failed();
          return;
        }
        cleanup();
        resolve(api);
      };
      const timeout = window.setTimeout(failed, 15000);

      if (window.turnstile) {
        loaded();
      } else {
        script.addEventListener('load', loaded);
        script.addEventListener('error', failed);
        if (!existingScript) {
          script.async = true;
          script.src = `${turnstileScriptURL}?render=explicit`;
          document.head.append(script);
        }
      }
    }).catch((error) => {
      turnstileReady = undefined;
      throw error;
    });

    return turnstileReady;
  };

  const verifyTurnstile = async (container, config, status) => {
    const { siteKey, action, messages } = config;
    if (!siteKey) throw new Error(messages.unavailable);

    status.textContent = messages.checking;
    const api = await loadTurnstile().catch(() => { throw new Error(messages.unavailable); });
    let widgetId;
    let timeout;

    try {
      return await new Promise((resolve, reject) => {
        const retry = () => reject(new Error(messages.retry));
        const unavailable = () => reject(new Error(messages.unavailable));
        timeout = window.setTimeout(unavailable, 20000);

        try {
          widgetId = api.render(container, {
            sitekey: siteKey,
            action,
            appearance: 'interaction-only',
            execution: 'execute',
            size: 'compact',
            retry: 'never',
            'refresh-expired': 'never',
            'refresh-timeout': 'never',
            'response-field': false,
            callback: (token) => { if (token) resolve(token); else retry(); },
            'before-interactive-callback': () => {
              window.clearTimeout(timeout);
              timeout = window.setTimeout(retry, 180000);
              status.textContent = messages.challenge;
              container.focus();
            },
            'error-callback': () => { unavailable(); return true; },
            'expired-callback': retry,
            'timeout-callback': retry,
            'unsupported-callback': unavailable
          });
          api.execute(widgetId);
        } catch (error) {
          unavailable();
        }
      });
    } finally {
      window.clearTimeout(timeout);
      // A fresh widget on each attempt keeps expired or redeemed tokens out of retries.
      if (widgetId) api.remove(widgetId);
    }
  };

  document.querySelectorAll('.wp-easyforms[data-config]').forEach((root) => {
    const config = JSON.parse(root.dataset.config);
    const form = root.querySelector('form');
    const status = root.querySelector('.wp-easyforms__status');
    const button = form.querySelector('[type="submit"]');
    const refresh = () => updateConditions(root, config, valuesFor(form));
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    refresh();

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (button.disabled) return;
      root.querySelectorAll('.wp-easyforms__error').forEach((node) => { node.textContent = ''; });
      root.querySelectorAll('[aria-invalid]').forEach((node) => node.removeAttribute('aria-invalid'));
      status.classList.remove('is-success', 'is-error');
      status.setAttribute('role', 'status');
      status.textContent = '';

      if (!form.reportValidity()) return;
      button.disabled = true;
      try {
        let turnstileToken;
        if (config.turnstile) {
          const container = root.querySelector('.wp-easyforms__turnstile');
          turnstileToken = await verifyTurnstile(container, config.turnstile, status);
          status.textContent = '';
          if (!form.reportValidity()) return;
        }

        form.setAttribute('aria-busy', 'true');
        status.textContent = 'Submitting…';
        const response = await fetch(config.endpoint, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            token: config.token,
            website: form.elements.website.value,
            values: valuesFor(form),
            turnstile_token: turnstileToken
          })
        });
        const body = await response.json();
        if (!response.ok) {
          const errors = body.data && body.data.fields ? body.data.fields : {};
          Object.entries(errors).forEach(([key, message]) => {
            const field = root.querySelector(`[data-field-key="${CSS.escape(key)}"]`);
            if (!field) return;
            field.querySelector('.wp-easyforms__error').textContent = message;
            const input = field.querySelector('input, select, textarea');
            if (input) input.setAttribute('aria-invalid', 'true');
          });
          throw new Error(body.message || 'The form could not be submitted.');
        }
        if (body.confirmation.type === 'redirect' && body.confirmation.redirect) {
          window.location.assign(body.confirmation.redirect);
          return;
        }
        form.reset();
        refresh();
        status.classList.add('is-success');
        status.textContent = body.confirmation.message || 'Thanks! Your submission has been received.';
        status.focus();
      } catch (error) {
        status.classList.remove('is-success');
        status.classList.add('is-error');
        status.setAttribute('role', 'alert');
        status.textContent = error.message;
        status.focus();
      } finally {
        button.disabled = false;
        form.removeAttribute('aria-busy');
      }
    });

    if (config.turnstile) button.disabled = false;
  });
}());
