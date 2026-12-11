(function (wp) {
  'use strict';

  const settings = window.wpEasyFormsAdmin;
  const { __, sprintf } = wp.i18n;
  wp.apiFetch.use(wp.apiFetch.createNonceMiddleware(settings.nonce));

  const fieldTypes = {
    text: 'Single line text', email: 'Email', textarea: 'Paragraph text', select: 'Dropdown',
    radio: 'Multiple choice', checkbox: 'Checkboxes', number: 'Number', tel: 'Phone',
    url: 'Website', date: 'Date', hidden: 'Hidden value', page_break: __('Page break', 'wp-easyforms')
  };
  const optionTypes = ['select', 'radio', 'checkbox'];
  const operators = {
    equals: 'equals', not_equals: 'does not equal', contains: 'contains', not_contains: 'does not contain',
    greater_than: 'is greater than', less_than: 'is less than', is_empty: 'is empty', not_empty: 'is not empty'
  };
  const emptyCondition = () => ({ enabled: false, action: 'show', relation: 'all', rules: [] });
  const state = settings.form;
  const savedFields = new WeakSet(state.id ? state.config.fields : []);
  const reservedKeys = new Set(state.config.retired_keys || []);
  let selectedIndex = null;

  const escapeHtml = (value) => String(value == null ? '' : value).replace(/[&<>'"]/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[character]));
  const keyFromLabel = (label, excludedField = null) => {
    const base = label.toLowerCase().replace(/[^a-z0-9_]+/g, '_').replace(/^_+|_+$/g, '') || 'field';
    let key = base;
    let number = 2;
    while (reservedKeys.has(key) || state.config.fields.some((field) => field !== excludedField && field.key === key)) key = `${base}_${number++}`;
    return key;
  };
  const valueFromChoiceLabel = (label, options, excludedOption) => {
    const base = label.toLowerCase().replace(/[^a-z0-9_]+/g, '_').replace(/^_+|_+$/g, '') || 'choice';
    let value = base;
    let number = 2;
    while (options.some((option) => option !== excludedOption && option.value === value)) value = `${base}_${number++}`;
    return value;
  };
  const newField = (type) => {
    const label = fieldTypes[type];
    if (type === 'page_break') return { key: keyFromLabel('page_break'), type, label: '', conditional: emptyCondition() };
    return {
      key: keyFromLabel(label), type, label, description: '', placeholder: '', default: '', required: false,
      options: optionTypes.includes(type) ? [{ label: 'First choice', value: 'first' }, { label: 'Second choice', value: 'second' }] : [],
      conditional: emptyCondition()
    };
  };
  const normalize = () => {
    state.config = state.config || {};
    state.config.fields = state.config.fields || [];
    state.config.notifications = state.config.notifications || [];
    state.config.confirmation = state.config.confirmation || { type: 'message', message: '', redirect: '' };
    state.config.fields.forEach((field) => { field.conditional = { ...emptyCondition(), ...(field.conditional || {}) }; });
    state.config.notifications.forEach((route) => { route.conditional = { ...emptyCondition(), ...(route.conditional || {}) }; });
  };
  normalize();

  const builderStatus = document.getElementById('wef-builder-status');
  const fieldLabel = (field) => field.label || (field.type === 'page_break' ? fieldTypes.page_break : field.key || fieldTypes[field.type]);
  const addField = (type, index = state.config.fields.length) => {
    const field = newField(type);
    state.config.fields.splice(index, 0, field);
    selectedIndex = index;
    renderFields();
    renderFieldSettings();
    // translators: %s is the form field label.
    builderStatus.textContent = sprintf(__('%s added.', 'wp-easyforms'), fieldLabel(field));
  };

  const palette = document.getElementById('wef-field-palette');
  Object.entries(fieldTypes).forEach(([type, label]) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'wef-palette-field';
    button.draggable = true;
    button.dataset.type = type;
    button.textContent = label;
    button.addEventListener('click', () => {
      addField(type);
      settingsPanel.querySelector('[data-setting="label"]').focus();
    });
    button.addEventListener('dragstart', (event) => {
      event.dataTransfer.setData('application/x-wef-type', type);
      event.dataTransfer.effectAllowed = 'copy';
    });
    palette.appendChild(button);
  });

  const canvas = document.getElementById('wef-canvas');
  const focusCard = (index, selector = '.wef-field-select') => {
    const card = canvas.children[index];
    const button = card?.querySelector(`${selector}:not(:disabled)`);
    (button || card?.querySelector('.wef-field-select') || palette.querySelector('button')).focus();
  };
  const renderFields = () => {
    canvas.innerHTML = '';
    if (!state.config.fields.length) {
      canvas.innerHTML = `<div class="wef-canvas-empty">${escapeHtml(__('Choose a field to start building.', 'wp-easyforms'))}</div>`;
      return;
    }
    state.config.fields.forEach((field, index) => {
      const card = document.createElement('div');
      card.className = 'wef-field-card';
      card.classList.toggle('is-selected', selectedIndex === index);
      card.classList.toggle('wef-page-break', field.type === 'page_break');
      card.draggable = true;
      card.dataset.index = index;
      // translators: %s is the form field label in each button name.
      const moveUp = sprintf(__('Move %s up', 'wp-easyforms'), fieldLabel(field));
      const moveDown = sprintf(__('Move %s down', 'wp-easyforms'), fieldLabel(field));
      const remove = sprintf(__('Delete %s', 'wp-easyforms'), fieldLabel(field));
      card.innerHTML = `
        <button type="button" class="wef-field-select" aria-controls="wef-field-settings"${selectedIndex === index ? ' aria-current="true"' : ''}>
          <span class="dashicons dashicons-move" aria-hidden="true"></span>
          <strong>${escapeHtml(fieldLabel(field))}</strong>
          <small>${escapeHtml(field.type === 'page_break' ? __('Starts a new step', 'wp-easyforms') : `${fieldTypes[field.type]} · ${field.key}`)}</small>
        </button>
        <div class="wef-card-actions">
          <button type="button" data-action="up" aria-label="${escapeHtml(moveUp)}"${index === 0 ? ' disabled' : ''}>↑</button>
          <button type="button" data-action="down" aria-label="${escapeHtml(moveDown)}"${index === state.config.fields.length - 1 ? ' disabled' : ''}>↓</button>
          <button type="button" data-action="delete" aria-label="${escapeHtml(remove)}">×</button>
        </div>`;
      card.querySelector('.wef-field-select').addEventListener('click', () => {
        selectedIndex = index;
        renderFields();
        renderFieldSettings();
        settingsPanel.querySelector('[data-setting="label"]').focus();
      });
      card.querySelector('[data-action="up"]').addEventListener('click', () => moveField(index, index - 1, 'up'));
      card.querySelector('[data-action="down"]').addEventListener('click', () => moveField(index, index + 1, 'down'));
      card.querySelector('[data-action="delete"]').addEventListener('click', () => {
        const route = state.config.notifications.findIndex((item) => item.enabled && item.conditional.enabled &&
          item.conditional.rules.some((rule) => rule.field === field.key));
        if (route !== -1) {
          // translators: %d is the notification route number.
          document.getElementById('wef-save-status').textContent = sprintf(__('Update or disable notification route %d before deleting this field.', 'wp-easyforms'), route + 1);
          return;
        }
        if (savedFields.has(field)) reservedKeys.add(field.key);
        // Keep unresolved notification references intact for review, even on paused routes.
        state.config.fields.forEach(({ conditional }) => {
          conditional.rules = conditional.rules.filter((rule) => rule.field !== field.key);
        });
        state.config.fields.splice(index, 1);
        selectedIndex = null;
        renderFields();
        renderFieldSettings();
        focusCard(Math.min(index, state.config.fields.length - 1));
        // translators: %s is the form field label.
        builderStatus.textContent = sprintf(__('%s deleted.', 'wp-easyforms'), fieldLabel(field));
      });
      card.addEventListener('dragstart', (event) => event.dataTransfer.setData('application/x-wef-index', String(index)));
      card.addEventListener('dragover', (event) => event.preventDefault());
      card.addEventListener('drop', (event) => {
        event.preventDefault();
        const type = event.dataTransfer.getData('application/x-wef-type');
        const oldIndex = event.dataTransfer.getData('application/x-wef-index');
        if (type) addField(type, index);
        else if (oldIndex !== '') moveField(Number(oldIndex), index);
      });
      canvas.appendChild(card);
    });
  };
  const moveField = (from, to, action) => {
    if (to < 0 || to >= state.config.fields.length || from === to) return;
    const [field] = state.config.fields.splice(from, 1);
    state.config.fields.splice(to, 0, field);
    selectedIndex = to;
    renderFields();
    renderFieldSettings();
    if (action) focusCard(to, `[data-action="${action}"]`);
    // translators: %1$s is the field label, %2$d is the new position, %3$d is the number of fields.
    builderStatus.textContent = sprintf(__('%1$s moved to position %2$d of %3$d.', 'wp-easyforms'), fieldLabel(field), to + 1, state.config.fields.length);
  };
  const eachCondition = (callback) => {
    state.config.fields.forEach((item) => callback(item.conditional));
    state.config.notifications.forEach((route) => callback(route.conditional));
  };
  const updateFieldReferences = (oldKey, newKey) => {
    eachCondition((condition) => (condition.rules || []).forEach((rule) => {
      if (rule.field === oldKey) rule.field = newKey;
    }));
    state.config.notifications.forEach((route) => ['reply_to', 'subject', 'message'].forEach((property) => {
      route[property] = String(route[property] || '').split(`{field:${oldKey}}`).join(`{field:${newKey}}`);
    }));
  };
  const updateChoiceReferences = (field, oldValue, newValue) => {
    if (oldValue === '' || oldValue === newValue) return;
    eachCondition((condition) => (condition.rules || []).forEach((rule) => {
      if (rule.field === field.key && String(rule.value) === String(oldValue)) rule.value = newValue;
    }));
    if (Array.isArray(field.default)) {
      field.default = field.default.map((value) => String(value) === String(oldValue) ? newValue : value);
    } else if (String(field.default) === String(oldValue)) {
      field.default = newValue;
    }
  };
  canvas.addEventListener('dragover', (event) => event.preventDefault());
  canvas.addEventListener('drop', (event) => {
    event.preventDefault();
    if (!state.config.fields.length) {
      const type = event.dataTransfer.getData('application/x-wef-type');
      if (type) addField(type);
    }
  });

  const inputRow = (label, name, value, type = 'text') => `<label>${escapeHtml(label)}<input type="${type}" data-setting="${name}" value="${escapeHtml(value)}"></label>`;
  const autocompleteEditor = (field) => {
    if (!settings.autocompleteFields.includes(field.type)) return '';
    const purposes = Object.entries(settings.autocompletePurposes)
      .map(([value, label]) => `<option value="${escapeHtml(value)}"${field.autocomplete === value ? ' selected' : ''}>${escapeHtml(label)}</option>`).join('');
    return `
      <label>${escapeHtml(__('Personal information purpose', 'wp-easyforms'))}
        <select data-setting="autocomplete" aria-describedby="wef-autocomplete-hint">
          <option value="">${escapeHtml(__('None', 'wp-easyforms'))}</option>${purposes}
        </select>
      </label>
      <p class="description" id="wef-autocomplete-hint">${escapeHtml(__('Choose a purpose when asking for the person’s own information, such as their name, email address or postal code.', 'wp-easyforms'))}</p>`;
  };
  const optionsEditor = (options) => {
    const rows = options.map((option, index) => {
      // translators: %d is the position of a choice in the list.
      const groupLabel = sprintf(__('Choice %d', 'wp-easyforms'), index + 1);
      return `
        <div class="wef-option-row" role="group" aria-label="${escapeHtml(groupLabel)}" data-option-index="${index}">
          <label><span>Label</span><input type="text" data-option-label value="${escapeHtml(option.label)}"></label>
          <label><span>Value</span><input type="text" data-option-value value="${escapeHtml(option.value)}"></label>
          <button type="button" class="button" data-remove-option aria-label="${escapeHtml(__('Remove choice', 'wp-easyforms'))}">−</button>
        </div>`;
    }).join('');
    return `<div class="wef-options"><div class="wef-options-header"><strong>Choices</strong><button type="button" class="button" data-add-option aria-label="Add choice">+</button></div>${rows || '<p class="description">No choices yet.</p>'}</div>`;
  };
  const fieldOptions = () => state.config.fields.filter((field) => field.type !== 'page_break')
    .map((field) => `<option value="${escapeHtml(field.key)}">${escapeHtml(field.label)}</option>`).join('');
  const conditionEditor = (condition, prefix) => {
    const rules = (condition.rules || []).map((rule, index) => {
      // translators: %d is the position of a condition rule in the list.
      const groupLabel = sprintf(__('Rule %d', 'wp-easyforms'), index + 1);
      const operatorOptions = Object.entries(operators)
        .map(([key, label]) => `<option value="${key}"${rule.operator === key ? ' selected' : ''}>${label}</option>`).join('');
      return `
        <div class="wef-condition-rule" data-rule="${index}" role="group" aria-label="${escapeHtml(groupLabel)}">
          <label>${escapeHtml(__('Field', 'wp-easyforms'))}
            <select data-condition-field><option value="">Choose field</option>${fieldOptions()}</select>
          </label>
          <label>${escapeHtml(__('Comparison', 'wp-easyforms'))}
            <select data-condition-operator>${operatorOptions}</select>
          </label>
          <label class="wef-condition-value">${escapeHtml(__('Comparison value', 'wp-easyforms'))}
            <input data-condition-value value="${escapeHtml(rule.value)}">
          </label>
          <button type="button" data-remove-rule aria-label="${escapeHtml(__('Remove rule', 'wp-easyforms'))}">×</button>
        </div>`;
    }).join('');
    return `
      <div class="wef-condition" data-prefix="${prefix}">
        <label><input type="checkbox" aria-controls="wef-condition-${prefix}" data-condition-enabled${condition.enabled ? ' checked' : ''}> Enable conditional logic</label>
        <div class="wef-condition-body" id="wef-condition-${prefix}"${condition.enabled ? '' : ' hidden'}>
          <label>Action <select data-condition-action><option value="show"${condition.action === 'show' ? ' selected' : ''}>Show / send</option><option value="hide"${condition.action === 'hide' ? ' selected' : ''}>Hide / do not send</option></select></label>
          <label>Match <select data-condition-relation><option value="all"${condition.relation === 'all' ? ' selected' : ''}>all rules</option><option value="any"${condition.relation === 'any' ? ' selected' : ''}>any rule</option></select></label>
          <div data-condition-rules>${rules}</div>
          <button type="button" class="button" data-add-rule>Add rule</button>
        </div>
      </div>`;
  };
  const bindCondition = (root, condition, onChange) => {
    const rerender = (selector) => {
      onChange();
      document.querySelector(`[data-prefix="${root.dataset.prefix}"] ${selector}`)?.focus();
    };
    root.querySelector('[data-condition-enabled]').addEventListener('change', (event) => {
      condition.enabled = event.target.checked;
      root.querySelector('.wef-condition-body').hidden = !condition.enabled;
    });
    root.querySelector('[data-condition-action]').addEventListener('change', (event) => { condition.action = event.target.value; });
    root.querySelector('[data-condition-relation]').addEventListener('change', (event) => { condition.relation = event.target.value; });
    root.querySelectorAll('[data-rule]').forEach((row) => {
      const rule = condition.rules[Number(row.dataset.rule)];
      const fieldSelect = row.querySelector('[data-condition-field]');
      fieldSelect.value = rule.field || '';
      fieldSelect.addEventListener('change', (event) => { rule.field = event.target.value; });
      row.querySelector('[data-condition-operator]').addEventListener('change', (event) => { rule.operator = event.target.value; });
      row.querySelector('[data-condition-value]').addEventListener('input', (event) => { rule.value = event.target.value; });
      row.querySelector('[data-remove-rule]').addEventListener('click', () => {
        const index = Number(row.dataset.rule);
        condition.rules.splice(index, 1);
        rerender(index < condition.rules.length ? `[data-rule="${index}"] [data-remove-rule]` : '[data-add-rule]');
      });
    });
    root.querySelector('[data-add-rule]').addEventListener('click', () => {
      condition.rules.push({ field: '', operator: 'equals', value: '' });
      rerender(`[data-rule="${condition.rules.length - 1}"] [data-condition-field]`);
    });
  };

  const settingsPanel = document.getElementById('wef-field-settings');
  const renderFieldSettings = () => {
    if (selectedIndex === null || !state.config.fields[selectedIndex]) {
      settingsPanel.innerHTML = '<p>Select a field to edit its settings.</p>';
      return;
    }
    const field = state.config.fields[selectedIndex];
    const backButton = `<button type="button" class="button" data-back-to-field>${escapeHtml(__('Back to field list', 'wp-easyforms'))}</button>`;
    if (field.type === 'page_break') {
      settingsPanel.innerHTML = `
        <h2>${escapeHtml(fieldTypes[field.type])}</h2>
        ${backButton}
        ${inputRow(__('Step title (optional)', 'wp-easyforms'), 'label', field.label)}
        <p class="description">${escapeHtml(__('Place a page break between fields to start a new step. Move it to the top to name the first step.', 'wp-easyforms'))}</p>`;
      settingsPanel.querySelector('[data-back-to-field]').addEventListener('click', () => focusCard(selectedIndex));
      settingsPanel.querySelector('[data-setting="label"]').addEventListener('input', (event) => {
        field.label = event.target.value;
        renderFields();
      });
      return;
    }
    field.options = field.options || [];
    settingsPanel.innerHTML = `
      <h2>${escapeHtml(fieldTypes[field.type])}</h2>
      ${backButton}
      ${inputRow('Label', 'label', field.label)}
      ${inputRow('Field key', 'key', field.key)}
      ${inputRow('Description', 'description', field.description)}
      ${inputRow('Placeholder', 'placeholder', field.placeholder)}
      ${inputRow('Default value', 'default', Array.isArray(field.default) ? field.default.join(',') : field.default)}
      ${autocompleteEditor(field)}
      <label><input type="checkbox" data-setting="required"${field.required ? ' checked' : ''}> Required</label>
      ${optionTypes.includes(field.type) ? optionsEditor(field.options) : ''}
      <h3>Conditional display</h3>
      ${conditionEditor(field.conditional, 'field')}`;
    settingsPanel.querySelector('[data-setting="key"]').readOnly = savedFields.has(field);
    settingsPanel.querySelector('[data-back-to-field]').addEventListener('click', () => focusCard(selectedIndex));
    settingsPanel.querySelectorAll('[data-setting]').forEach((input) => {
      const name = input.dataset.setting;
      const eventName = input.type === 'checkbox' ? 'change' : 'input';
      input.addEventListener(eventName, () => {
        if (name === 'required') field.required = input.checked;
        else if (name === 'label') {
          const oldKey = field.key;
          field.label = input.value;
          if (!savedFields.has(field)) {
            field.key = keyFromLabel(field.label, field);
            updateFieldReferences(oldKey, field.key);
            settingsPanel.querySelector('[data-setting="key"]').value = field.key;
          }
        } else if (name === 'key') {
          const oldKey = field.key;
          field.key = input.value.toLowerCase().replace(/[^a-z0-9_]/g, '_');
          updateFieldReferences(oldKey, field.key);
        }
        else field[name] = input.value;
        if (name === 'label' || name === 'key') renderFields();
      });
    });
    settingsPanel.querySelectorAll('[data-option-index]').forEach((row) => {
      const index = Number(row.dataset.optionIndex);
      const option = field.options[index];
      row.querySelector('[data-option-label]').addEventListener('input', (event) => {
        const oldValue = option.value;
        option.label = event.target.value;
        option.value = valueFromChoiceLabel(option.label, field.options, option);
        updateChoiceReferences(field, oldValue, option.value);
        row.querySelector('[data-option-value]').value = option.value;
        settingsPanel.querySelector('[data-setting="default"]').value = Array.isArray(field.default) ? field.default.join(',') : field.default;
      });
      row.querySelector('[data-option-value]').addEventListener('input', (event) => {
        const oldValue = option.value;
        option.value = event.target.value;
        updateChoiceReferences(field, oldValue, option.value);
      });
      row.querySelector('[data-remove-option]').addEventListener('click', () => {
        field.options.splice(index, 1);
        renderFieldSettings();
        const next = settingsPanel.querySelector(`[data-option-index="${index}"] [data-remove-option]`);
        (next || settingsPanel.querySelector('[data-add-option]')).focus();
      });
    });
    const addOption = settingsPanel.querySelector('[data-add-option]');
    if (addOption) {
      addOption.addEventListener('click', () => {
        let number = field.options.length + 1;
        while (field.options.some((option) => option.value === `choice_${number}`)) number += 1;
        field.options.push({ label: `Choice ${number}`, value: `choice_${number}` });
        renderFieldSettings();
        settingsPanel.querySelector(`[data-option-index="${field.options.length - 1}"] [data-option-label]`).focus();
      });
    }
    bindCondition(settingsPanel.querySelector('.wef-condition'), field.conditional, renderFieldSettings);
  };

  const notificationsPanel = document.getElementById('wef-notifications');
  const addNotification = document.getElementById('wef-add-notification');
  const renderNotifications = () => {
    notificationsPanel.innerHTML = '';
    state.config.notifications.forEach((route, index) => {
      const card = document.createElement('section');
      card.className = 'wef-notification';
      card.innerHTML = `<div class="wef-notification-header"><h2>${escapeHtml(route.name || `Route ${index + 1}`)}</h2><button type="button" class="button-link-delete">Remove</button></div><label><input type="checkbox" data-route="enabled"${route.enabled ? ' checked' : ''}> Enabled</label>${inputRow('Route name', 'name', route.name)}${inputRow('Send to', 'to', route.to)}<p class="description">Use one or more fixed, comma-separated email addresses. Route by adding conditions below.</p>${inputRow('From email', 'from_email', route.from_email, 'email')}<p class="description">Use an address authorized by your mail server. Blank uses the WordPress administrator email; mail plugins may override it.</p>${inputRow('From name', 'from_name', route.from_name)}${inputRow('Reply-to', 'reply_to', route.reply_to)}${inputRow('Subject', 'subject', route.subject)}<label>Message<textarea data-route="message">${escapeHtml(route.message)}</textarea></label><p class="description">Merge tags: {all_fields}, {field:field_key}, {entry_id}, {entry_url}, {form_title}, {site_name}</p><h3>Routing condition</h3>${conditionEditor(route.conditional, `notification-${index}`)}`;
      const remove = card.querySelector('.button-link-delete');
      const nameRemove = () => {
        // translators: %s is the name of the notification route.
        remove.setAttribute('aria-label', sprintf(__('Remove %s', 'wp-easyforms'), card.querySelector('h2').textContent));
      };
      nameRemove();
      remove.addEventListener('click', () => {
        state.config.notifications.splice(index, 1);
        renderNotifications();
        (notificationsPanel.children[index]?.querySelector('[data-setting="name"]') || addNotification).focus();
      });
      card.querySelectorAll('[data-setting], [data-route]').forEach((input) => {
        const name = input.dataset.route || input.dataset.setting;
        const eventName = input.type === 'checkbox' ? 'change' : 'input';
        input.addEventListener(eventName, () => {
          route[name] = input.type === 'checkbox' ? input.checked : input.value;
          if (name === 'name') {
            card.querySelector('h2').textContent = input.value || `Route ${index + 1}`;
            nameRemove();
          }
        });
      });
      bindCondition(card.querySelector('.wef-condition'), route.conditional, renderNotifications);
      notificationsPanel.appendChild(card);
    });
  };
  addNotification.addEventListener('click', () => {
    state.config.notifications.push({ name: `Route ${state.config.notifications.length + 1}`, enabled: true, to: '', from_email: settings.adminEmail || '', from_name: settings.siteName || '', reply_to: '', subject: 'New submission: {form_title}', message: '{all_fields}', conditional: emptyCondition() });
    renderNotifications();
    notificationsPanel.lastElementChild.querySelector('[data-setting="name"]').focus();
  });

  const confirmationPanel = document.getElementById('wef-confirmation');
  const renderConfirmation = () => {
    const confirmation = state.config.confirmation;
    confirmationPanel.innerHTML = `<h2>After submission</h2><label>Action<select data-confirmation="type"><option value="message"${confirmation.type === 'message' ? ' selected' : ''}>Show a message</option><option value="redirect"${confirmation.type === 'redirect' ? ' selected' : ''}>Redirect to a URL</option></select></label><label>Success message<textarea data-confirmation="message">${escapeHtml(confirmation.message)}</textarea></label><label>Redirect URL<input type="url" data-confirmation="redirect" value="${escapeHtml(confirmation.redirect)}"></label>`;
    confirmationPanel.querySelectorAll('[data-confirmation]').forEach((input) => input.addEventListener('input', () => { confirmation[input.dataset.confirmation] = input.value; }));
  };

  const builder = document.querySelector('.wef-builder');
  const tabButtons = Array.from(document.querySelectorAll('[data-tab]'));
  const activateTab = (button) => {
    const fieldsActive = button.dataset.tab === 'fields';
    tabButtons.forEach((item) => {
      const active = item === button;
      item.classList.toggle('is-active', active);
      item.setAttribute('aria-selected', String(active));
      item.tabIndex = active ? 0 : -1;
    });
    document.querySelectorAll('[data-panel]').forEach((panel) => { panel.hidden = panel.dataset.panel !== button.dataset.tab; });
    builder.querySelectorAll('[data-field-tool]').forEach((tool) => { tool.hidden = !fieldsActive; });
    builder.classList.toggle('is-content-mode', !fieldsActive);
    if (button.dataset.tab === 'notifications') renderNotifications();
    if (button.dataset.tab === 'confirmation') renderConfirmation();
  };
  tabButtons.forEach((button, index) => {
    button.addEventListener('click', () => activateTab(button));
    button.addEventListener('keydown', (event) => {
      let nextIndex = null;
      if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabButtons.length) % tabButtons.length;
      if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabButtons.length;
      if (event.key === 'Home') nextIndex = 0;
      if (event.key === 'End') nextIndex = tabButtons.length - 1;
      if (nextIndex === null) return;
      event.preventDefault();
      tabButtons[nextIndex].focus();
      activateTab(tabButtons[nextIndex]);
    });
  });

  const titleInput = document.getElementById('wef-title');
  const statusInput = document.getElementById('wef-status');
  const turnstileInput = document.getElementById('wef-turnstile-enabled');
  titleInput.value = state.title;
  statusInput.value = state.status;
  turnstileInput.checked = state.config.turnstile_enabled === true;
  titleInput.addEventListener('input', () => { state.title = titleInput.value; });
  statusInput.addEventListener('change', () => { state.status = statusInput.value; });
  turnstileInput.addEventListener('change', () => { state.config.turnstile_enabled = turnstileInput.checked; });
  document.getElementById('wef-save').addEventListener('click', async () => {
    const button = document.getElementById('wef-save');
    const status = document.getElementById('wef-save-status');
    if (button.hasAttribute('aria-disabled')) return;
    button.setAttribute('aria-disabled', 'true');
    status.textContent = 'Saving…';
    try {
      const isNew = !state.id;
      if (state.config.fields.some((field) => reservedKeys.has(field.key))) {
        throw new Error(__('A deleted field used this key. Give the new field a different key.', 'wp-easyforms'));
      }
      const submittedFields = state.config.fields.slice();
      const saved = await wp.apiFetch({ path: `/wp-easyforms/v1/forms${state.id ? `/${state.id}` : ''}`, method: state.id ? 'PUT' : 'POST', data: { title: state.title, status: state.status, config: state.config } });
      state.id = saved.id;
      submittedFields.forEach((field) => savedFields.add(field));
      renderFieldSettings();
      status.textContent = 'Saved.';
      if (isNew) window.history.replaceState({}, '', `${settings.adminUrl}&id=${saved.id}`);
    } catch (error) {
      status.textContent = error.message || 'Save failed.';
    } finally {
      button.removeAttribute('aria-disabled');
    }
  });

  renderFields();
  renderFieldSettings();
  renderNotifications();
  renderConfirmation();
}(window.wp));
