(function (wp) {
  'use strict';

  const settings = window.wpEasyFormsAdmin;
  wp.apiFetch.use(wp.apiFetch.createNonceMiddleware(settings.nonce));

  const fieldTypes = {
    text: 'Single line text', email: 'Email', textarea: 'Paragraph text', select: 'Dropdown',
    radio: 'Multiple choice', checkbox: 'Checkboxes', number: 'Number', tel: 'Phone',
    url: 'Website', date: 'Date', hidden: 'Hidden value'
  };
  const optionTypes = ['select', 'radio', 'checkbox'];
  const operators = {
    equals: 'equals', not_equals: 'does not equal', contains: 'contains', not_contains: 'does not contain',
    greater_than: 'is greater than', less_than: 'is less than', is_empty: 'is empty', not_empty: 'is not empty'
  };
  const emptyCondition = () => ({ enabled: false, action: 'show', relation: 'all', rules: [] });
  const state = settings.form || {
    id: 0,
    title: 'Untitled Form',
    status: 'draft',
    config: {
      fields: [],
      notifications: [{ name: 'Site administrator', enabled: true, to: settings.adminEmail || '', from_email: settings.adminEmail || '', from_name: settings.siteName || '', reply_to: '', subject: 'New submission: {form_title}', message: '{all_fields}', conditional: emptyCondition() }],
      confirmation: { type: 'message', message: 'Thanks! Your submission has been received.', redirect: '' }
    }
  };
  let selectedIndex = null;

  const escapeHtml = (value) => String(value == null ? '' : value).replace(/[&<>'"]/g, (character) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[character]));
  const keyFromLabel = (label, excludedField = null) => {
    const base = label.toLowerCase().replace(/[^a-z0-9_]+/g, '_').replace(/^_+|_+$/g, '') || 'field';
    let key = base;
    let number = 2;
    while (state.config.fields.some((field) => field !== excludedField && field.key === key)) key = `${base}_${number++}`;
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

  const addField = (type, index = state.config.fields.length) => {
    state.config.fields.splice(index, 0, newField(type));
    selectedIndex = index;
    renderFields();
    renderFieldSettings();
  };

  const palette = document.getElementById('wef-field-palette');
  Object.entries(fieldTypes).forEach(([type, label]) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'wef-palette-field';
    button.draggable = true;
    button.dataset.type = type;
    button.textContent = label;
    button.addEventListener('click', () => addField(type));
    button.addEventListener('dragstart', (event) => {
      event.dataTransfer.setData('application/x-wef-type', type);
      event.dataTransfer.effectAllowed = 'copy';
    });
    palette.appendChild(button);
  });

  const canvas = document.getElementById('wef-canvas');
  const renderFields = () => {
    canvas.innerHTML = '';
    if (!state.config.fields.length) {
      canvas.innerHTML = '<div class="wef-canvas-empty">Drop fields here to start building.</div>';
      return;
    }
    state.config.fields.forEach((field, index) => {
      const card = document.createElement('div');
      card.className = `wef-field-card${selectedIndex === index ? ' is-selected' : ''}`;
      card.draggable = true;
      card.dataset.index = index;
      card.innerHTML = `<button type="button" class="wef-field-select"><span class="dashicons dashicons-move" aria-hidden="true"></span><strong>${escapeHtml(field.label)}</strong><small>${escapeHtml(fieldTypes[field.type])} · ${escapeHtml(field.key)}</small></button><div class="wef-card-actions"><button type="button" data-action="up" aria-label="Move up">↑</button><button type="button" data-action="down" aria-label="Move down">↓</button><button type="button" data-action="delete" aria-label="Delete">×</button></div>`;
      card.querySelector('.wef-field-select').addEventListener('click', () => { selectedIndex = index; renderFields(); renderFieldSettings(); });
      card.querySelector('[data-action="up"]').addEventListener('click', () => moveField(index, index - 1));
      card.querySelector('[data-action="down"]').addEventListener('click', () => moveField(index, index + 1));
      card.querySelector('[data-action="delete"]').addEventListener('click', () => {
        removeFieldReferences(field.key);
        state.config.fields.splice(index, 1);
        selectedIndex = null;
        renderFields();
        renderFieldSettings();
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
  const moveField = (from, to) => {
    if (to < 0 || to >= state.config.fields.length || from === to) return;
    const [field] = state.config.fields.splice(from, 1);
    state.config.fields.splice(to, 0, field);
    selectedIndex = to;
    renderFields();
    renderFieldSettings();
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
  const removeFieldReferences = (key) => {
    eachCondition((condition) => { condition.rules = (condition.rules || []).filter((rule) => rule.field !== key); });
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
  const optionsEditor = (options) => {
    const rows = options.map((option, index) => `<div class="wef-option-row" data-option-index="${index}"><label><span>Label</span><input type="text" data-option-label value="${escapeHtml(option.label)}"></label><label><span>Value</span><input type="text" data-option-value value="${escapeHtml(option.value)}"></label><button type="button" class="button" data-remove-option aria-label="Remove choice">−</button></div>`).join('');
    return `<div class="wef-options"><div class="wef-options-header"><strong>Choices</strong><button type="button" class="button" data-add-option aria-label="Add choice">+</button></div>${rows || '<p class="description">No choices yet.</p>'}</div>`;
  };
  const fieldOptions = () => state.config.fields.map((field) => `<option value="${escapeHtml(field.key)}">${escapeHtml(field.label)}</option>`).join('');
  const conditionEditor = (condition, prefix) => {
    const rules = (condition.rules || []).map((rule, index) => `<div class="wef-condition-rule" data-rule="${index}"><select data-condition-field><option value="">Choose field</option>${fieldOptions()}</select><select data-condition-operator>${Object.entries(operators).map(([key, label]) => `<option value="${key}"${rule.operator === key ? ' selected' : ''}>${label}</option>`).join('')}</select><input data-condition-value value="${escapeHtml(rule.value)}" aria-label="Comparison value"><button type="button" data-remove-rule aria-label="Remove rule">×</button></div>`).join('');
    return `<div class="wef-condition" data-prefix="${prefix}"><label><input type="checkbox" data-condition-enabled${condition.enabled ? ' checked' : ''}> Enable conditional logic</label><div class="wef-condition-body"${condition.enabled ? '' : ' hidden'}><label>Action <select data-condition-action><option value="show"${condition.action === 'show' ? ' selected' : ''}>Show / send</option><option value="hide"${condition.action === 'hide' ? ' selected' : ''}>Hide / do not send</option></select></label><label>Match <select data-condition-relation><option value="all"${condition.relation === 'all' ? ' selected' : ''}>all rules</option><option value="any"${condition.relation === 'any' ? ' selected' : ''}>any rule</option></select></label><div data-condition-rules>${rules}</div><button type="button" class="button" data-add-rule>Add rule</button></div></div>`;
  };
  const bindCondition = (root, condition, onChange) => {
    const rerender = () => onChange();
    root.querySelector('[data-condition-enabled]').addEventListener('change', (event) => { condition.enabled = event.target.checked; rerender(); });
    root.querySelector('[data-condition-action]').addEventListener('change', (event) => { condition.action = event.target.value; });
    root.querySelector('[data-condition-relation]').addEventListener('change', (event) => { condition.relation = event.target.value; });
    root.querySelectorAll('[data-rule]').forEach((row) => {
      const rule = condition.rules[Number(row.dataset.rule)];
      const fieldSelect = row.querySelector('[data-condition-field]');
      fieldSelect.value = rule.field || '';
      fieldSelect.addEventListener('change', (event) => { rule.field = event.target.value; });
      row.querySelector('[data-condition-operator]').addEventListener('change', (event) => { rule.operator = event.target.value; });
      row.querySelector('[data-condition-value]').addEventListener('input', (event) => { rule.value = event.target.value; });
      row.querySelector('[data-remove-rule]').addEventListener('click', () => { condition.rules.splice(Number(row.dataset.rule), 1); rerender(); });
    });
    root.querySelector('[data-add-rule]').addEventListener('click', () => { condition.rules.push({ field: '', operator: 'equals', value: '' }); rerender(); });
  };

  const settingsPanel = document.getElementById('wef-field-settings');
  const renderFieldSettings = () => {
    if (selectedIndex === null || !state.config.fields[selectedIndex]) {
      settingsPanel.innerHTML = '<p>Select a field to edit its settings.</p>';
      return;
    }
    const field = state.config.fields[selectedIndex];
    field.options = field.options || [];
    settingsPanel.innerHTML = `<h2>${escapeHtml(fieldTypes[field.type])}</h2>${inputRow('Label', 'label', field.label)}${inputRow('Field key', 'key', field.key)}${inputRow('Description', 'description', field.description)}${inputRow('Placeholder', 'placeholder', field.placeholder)}${inputRow('Default value', 'default', Array.isArray(field.default) ? field.default.join(',') : field.default)}<label><input type="checkbox" data-setting="required"${field.required ? ' checked' : ''}> Required</label>${optionTypes.includes(field.type) ? optionsEditor(field.options) : ''}<h3>Conditional display</h3>${conditionEditor(field.conditional, 'field')}`;
    settingsPanel.querySelectorAll('[data-setting]').forEach((input) => {
      const name = input.dataset.setting;
      const eventName = input.type === 'checkbox' ? 'change' : 'input';
      input.addEventListener(eventName, () => {
        if (name === 'required') field.required = input.checked;
        else if (name === 'label') {
          const oldKey = field.key;
          field.label = input.value;
          field.key = keyFromLabel(field.label, field);
          updateFieldReferences(oldKey, field.key);
          settingsPanel.querySelector('[data-setting="key"]').value = field.key;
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
      });
    });
    const addOption = settingsPanel.querySelector('[data-add-option]');
    if (addOption) {
      addOption.addEventListener('click', () => {
        let number = field.options.length + 1;
        while (field.options.some((option) => option.value === `choice_${number}`)) number += 1;
        field.options.push({ label: `Choice ${number}`, value: `choice_${number}` });
        renderFieldSettings();
      });
    }
    bindCondition(settingsPanel.querySelector('.wef-condition'), field.conditional, renderFieldSettings);
  };

  const notificationsPanel = document.getElementById('wef-notifications');
  const renderNotifications = () => {
    notificationsPanel.innerHTML = '';
    state.config.notifications.forEach((route, index) => {
      const card = document.createElement('section');
      card.className = 'wef-notification';
      card.innerHTML = `<div class="wef-notification-header"><h2>${escapeHtml(route.name || `Route ${index + 1}`)}</h2><button type="button" class="button-link-delete">Remove</button></div><label><input type="checkbox" data-route="enabled"${route.enabled ? ' checked' : ''}> Enabled</label>${inputRow('Route name', 'name', route.name)}${inputRow('Send to', 'to', route.to)}<p class="description">Use one or more fixed, comma-separated email addresses. Route by adding conditions below.</p>${inputRow('From email', 'from_email', route.from_email, 'email')}<p class="description">Use an address authorized by your mail server. Blank uses the WordPress administrator email; mail plugins may override it.</p>${inputRow('From name', 'from_name', route.from_name)}${inputRow('Reply-to', 'reply_to', route.reply_to)}${inputRow('Subject', 'subject', route.subject)}<label>Message<textarea data-route="message">${escapeHtml(route.message)}</textarea></label><p class="description">Merge tags: {all_fields}, {field:field_key}, {entry_id}, {entry_url}, {form_title}, {site_name}</p><h3>Routing condition</h3>${conditionEditor(route.conditional, `notification-${index}`)}`;
      card.querySelector('.button-link-delete').addEventListener('click', () => { state.config.notifications.splice(index, 1); renderNotifications(); });
      card.querySelectorAll('[data-setting], [data-route]').forEach((input) => {
        const name = input.dataset.route || input.dataset.setting;
        const eventName = input.type === 'checkbox' ? 'change' : 'input';
        input.addEventListener(eventName, () => { route[name] = input.type === 'checkbox' ? input.checked : input.value; if (name === 'name') card.querySelector('h2').textContent = input.value || `Route ${index + 1}`; });
      });
      bindCondition(card.querySelector('.wef-condition'), route.conditional, renderNotifications);
      notificationsPanel.appendChild(card);
    });
  };
  document.getElementById('wef-add-notification').addEventListener('click', () => {
    state.config.notifications.push({ name: `Route ${state.config.notifications.length + 1}`, enabled: true, to: '', from_email: settings.adminEmail || '', from_name: settings.siteName || '', reply_to: '', subject: 'New submission: {form_title}', message: '{all_fields}', conditional: emptyCondition() });
    renderNotifications();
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
    button.disabled = true;
    status.textContent = 'Saving…';
    try {
      const saved = await wp.apiFetch({ path: `/wp-easyforms/v1/forms${state.id ? `/${state.id}` : ''}`, method: state.id ? 'PUT' : 'POST', data: { title: state.title, status: state.status, config: state.config } });
      state.id = saved.id;
      status.textContent = 'Saved.';
      if (!settings.form) window.history.replaceState({}, '', `${settings.adminUrl}&id=${saved.id}`);
    } catch (error) {
      status.textContent = error.message || 'Save failed.';
    } finally {
      button.disabled = false;
    }
  });

  renderFields();
  renderFieldSettings();
  renderNotifications();
  renderConfirmation();
}(window.wp));
