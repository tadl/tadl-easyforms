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
      case 'is_empty': return !values.length || (values.length === 1 && values[0].trim() === '');
      case 'not_empty': return values.length > 0 && (values.length > 1 || values[0].trim() !== '');
      default: return values.includes(expected);
    }
  };

  const valuesFor = (form) => {
    const values = Object.create(null);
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

  const updateConditions = (fields, config, values) => {
    config.fields.forEach((field) => {
      const wrapper = fields.get(field.key);
      if (!wrapper || !field.conditional || !field.conditional.enabled) return;
      const matched = conditionMatches(field.conditional, values);
      const visible = field.conditional.action === 'hide' ? !matched : matched;
      if (wrapper.type === 'hidden') {
        wrapper.disabled = !visible;
        return;
      }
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
    const widget = container.querySelector('[data-turnstile-widget]');
    const cancel = container.querySelector('[data-turnstile-cancel]');
    let widgetId;
    let timeout;
    let stop;

    try {
      return await new Promise((resolve, reject) => {
        const retry = () => reject(new Error(messages.retry));
        const unavailable = () => reject(new Error(messages.unavailable));
        stop = retry;
        cancel.addEventListener('click', stop);
        timeout = window.setTimeout(unavailable, 20000);

        try {
          container.hidden = false;
          widgetId = api.render(widget, {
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
              status.textContent = messages.challenge;
              cancel.hidden = false;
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
      cancel.removeEventListener('click', stop);
      cancel.hidden = true;
      container.hidden = true;
      // A fresh widget on each attempt keeps expired or redeemed tokens out of retries.
      if (widgetId) api.remove(widgetId);
    }
  };

  document.querySelectorAll('.wp-easyforms[data-config]').forEach((root) => {
    const config = JSON.parse(root.dataset.config);
    const form = root.querySelector('form');
    const fields = new Map(Array.from(form.querySelectorAll('[data-field-key]'), (field) => [field.dataset.fieldKey, field]));
    const status = root.querySelector('.wp-easyforms__status');
    const statusMessage = status.querySelector('p');
    const statusList = status.querySelector('ul');
    const progress = root.querySelector('.wp-easyforms__progress');
    const button = form.querySelector('[type="submit"]');
    const submitLabel = button.textContent;
    const back = form.querySelector('[data-step-back]');
    const steps = Array.from(form.querySelectorAll('[data-wef-step]'));
    let activeStep;
    let availableSteps = [];
    const neighboringStep = (offset) => availableSteps[availableSteps.indexOf(activeStep) + offset];
    const showStep = (step, focus = false) => {
      if (step !== activeStep) {
        activeStep = step;
        steps.forEach((item) => { item.hidden = item !== step; });
      }
      const backHidden = !neighboringStep(-1);
      const buttonLabel = neighboringStep(1) ? config.messages.next : submitLabel;
      if (back.hidden !== backHidden) back.hidden = backHidden;
      if (button.textContent !== buttonLabel) button.textContent = buttonLabel;
      const heading = step.querySelector('[data-step-heading]');
      const counter = heading.querySelector('[data-step-count]');
      const stepLabel = config.messages.step
        .replace('%1$d', String(availableSteps.indexOf(step) + 1))
        .replace('%2$d', String(availableSteps.length));
      if (counter.textContent !== stepLabel) counter.textContent = stepLabel;
      if (heading.hidden) heading.hidden = false;
      if (focus) heading.focus();
    };
    const refresh = () => {
      updateConditions(fields, config, valuesFor(form));
      if (steps.length) {
        availableSteps = steps.filter((step) => step.querySelector('.wp-easyforms__field:not([hidden])'));
        if (!availableSteps.length) availableSteps = [steps[0]];
        if (availableSteps.includes(activeStep)) {
          showStep(activeStep);
        } else {
          const next = availableSteps.find((step) => steps.indexOf(step) > steps.indexOf(activeStep));
          showStep(next || availableSteps[availableSteps.length - 1], Boolean(activeStep));
        }
      }
      if (statusList.hidden) return;
      Array.from(statusList.children).forEach((item) => {
        const field = fields.get(item.dataset.errorField);
        if (!field.hidden) return;
        item.remove();
        field.querySelector('.wp-easyforms__error').textContent = '';
        field.querySelectorAll('[aria-invalid]').forEach((input) => input.removeAttribute('aria-invalid'));
      });
      if (!statusList.childElementCount) {
        statusList.hidden = true;
        status.hidden = true;
      }
    };
    const presentFeedback = (message, kind, errors = {}) => {
      status.classList.toggle('is-success', kind === 'success');
      status.classList.toggle('is-error', kind === 'error');
      statusList.replaceChildren();
      Object.entries(errors).forEach(([key, error]) => {
        const field = fields.get(key);
        if (!field || field.hidden) return;
        const errorText = field.querySelector('.wp-easyforms__error');
        if (!errorText) return;
        const controls = Array.from(field.querySelectorAll('input, select, textarea'));
        const target = controls.find((control) => control.checked || !control.validity.valid) || controls[0];
        errorText.textContent = error;
        controls.forEach((control) => control.setAttribute('aria-invalid', 'true'));

        const item = document.createElement('li');
        item.dataset.errorField = key;
        if (target) {
          const step = field.closest('[data-wef-step]');
          if (!statusList.childElementCount && step !== activeStep && availableSteps.includes(step)) showStep(step);
          const link = document.createElement('a');
          link.href = `#${target.id}`;
          link.textContent = field.dataset.fieldLabel;
          link.addEventListener('click', (event) => {
            event.preventDefault();
            if (target.disabled || field.hidden) return;
            if (step !== activeStep && availableSteps.includes(step)) showStep(step);
            target.focus();
          });
          item.append(link, ': ');
        }
        item.append(error);
        statusList.append(item);
      });
      statusList.hidden = !statusList.childElementCount;
      statusMessage.textContent = statusList.hidden && Object.keys(errors).length ? config.messages.failed : message;
      status.hidden = false;
      status.focus();
    };
    const validate = (scope = form) => {
      const errors = Object.create(null);
      fields.forEach((field, key) => {
        if (field.hidden || field.type === 'hidden' || !scope.contains(field)) return;
        const invalid = Array.from(field.querySelectorAll('input, select, textarea'))
          .find((input) => !input.validity.valid);
        if (invalid) errors[key] = invalid.validationMessage;
        else if (field.hasAttribute('data-choice-required') && !field.querySelector('input:checked')) {
          errors[key] = config.messages.checkbox;
        }
      });
      if (!Object.keys(errors).length) return true;
      presentFeedback(config.messages.invalid, 'error', errors);
      return false;
    };

    const clearFeedback = () => {
      root.querySelectorAll('.wp-easyforms__error').forEach((node) => { node.textContent = ''; });
      root.querySelectorAll('[aria-invalid]').forEach((node) => node.removeAttribute('aria-invalid'));
      statusList.hidden = true;
      status.hidden = true;
    };

    back?.addEventListener('click', () => {
      if (button.hasAttribute('aria-disabled')) return;
      const previous = neighboringStep(-1);
      if (!previous) return;
      clearFeedback();
      showStep(previous, true);
    });
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    refresh();

    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (button.hasAttribute('aria-disabled')) return;
      clearFeedback();
      const next = neighboringStep(1);
      if (next) {
        if (validate(activeStep)) showStep(next, true);
        return;
      }

      if (!validate()) return;
      button.setAttribute('aria-disabled', 'true');
      back?.setAttribute('aria-disabled', 'true');
      try {
        let turnstileToken;
        if (config.turnstile) {
          const container = root.querySelector('.wp-easyforms__turnstile');
          try {
            turnstileToken = await verifyTurnstile(container, config.turnstile, progress);
          } catch (error) {
            presentFeedback(error.message, 'error');
            return;
          }
          if (neighboringStep(1) || !validate()) return;
        }

        progress.textContent = config.messages.submitting;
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
          presentFeedback(body.message || config.messages.failed, 'error', body.data?.fields);
          return;
        }
        if (body.confirmation.type === 'redirect' && body.confirmation.redirect) {
          window.location.assign(body.confirmation.redirect);
          return;
        }
        form.reset();
        refresh();
        if (availableSteps.length) showStep(availableSteps[0]);
        presentFeedback(body.confirmation.message || config.messages.success, 'success');
      } catch (error) {
        presentFeedback(config.messages.failed, 'error');
      } finally {
        button.removeAttribute('aria-disabled');
        back?.removeAttribute('aria-disabled');
        progress.textContent = '';
      }
    });

    button.disabled = false;
  });
}());
