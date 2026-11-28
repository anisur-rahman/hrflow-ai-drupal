/**
 * @file
 * HR assistant chat: sends questions and renders the streamed answers.
 */
((Drupal, drupalSettings, once) => {
  const settings = drupalSettings.hrflowAssistant;
  let csrfToken = null;

  async function getToken() {
    if (!csrfToken) {
      const response = await fetch(settings.tokenUrl, { credentials: 'same-origin' });
      csrfToken = await response.text();
    }
    return csrfToken;
  }

  /**
   * Adds a message bubble and returns its text element.
   */
  function addMessage(list, role, text) {
    const item = document.createElement('li');
    item.className = `hrflow-assistant__message hrflow-assistant__message--${role}`;
    const body = document.createElement('div');
    body.className = 'hrflow-assistant__text';
    body.textContent = text;
    item.appendChild(body);
    list.appendChild(item);
    item.scrollIntoView({ block: 'end', behavior: 'smooth' });
    return body;
  }

  /**
   * Shows the cited sections as links under an answer.
   */
  function addSources(textElement, sources) {
    if (!sources || !sources.length) {
      return;
    }
    const wrapper = document.createElement('div');
    wrapper.className = 'hrflow-assistant__sources';
    const heading = document.createElement('strong');
    heading.textContent = Drupal.t('Sources');
    wrapper.appendChild(heading);
    const list = document.createElement('ul');
    sources.forEach((source) => {
      const item = document.createElement('li');
      const label = `[${source.n}] ${source.title} – ${source.section}`;
      // Only site-relative links; the server already filters, this is a guard.
      if (typeof source.url === 'string' && source.url.startsWith('/') && !source.url.startsWith('//')) {
        const link = document.createElement('a');
        link.href = source.url;
        link.textContent = label;
        item.appendChild(link);
      }
      else {
        item.textContent = label;
      }
      list.appendChild(item);
    });
    wrapper.appendChild(list);
    textElement.parentElement.appendChild(wrapper);
  }

  Drupal.behaviors.hrflowAssistant = {
    attach(context) {
      once('hrflow-assistant', '[data-hrflow-assistant]', context).forEach((root) => {
        const form = root.querySelector('[data-form]');
        const question = root.querySelector('[data-question]');
        const model = root.querySelector('[data-model]');
        const submit = root.querySelector('[data-submit]');
        const messages = root.querySelector('[data-messages]');
        // Previous turns, sent with each question: [{role, text}].
        let history = [];

        async function ask(text) {
          submit.disabled = true;
          addMessage(messages, 'user', text);
          const answer = addMessage(messages, 'assistant', Drupal.t('Searching the HR policies…'));
          answer.parentElement.classList.add('is-pending');
          let streamed = '';

          try {
            const response = await fetch(settings.askUrl, {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': await getToken() },
              body: JSON.stringify({ question: text, history, model: model.value }),
            });
            if (!response.ok || !response.body) {
              const error = await response.json().catch(() => ({}));
              throw new Error(error.message || `HTTP ${response.status}`);
            }

            // Newline-delimited JSON events.
            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            let finished = false;
            while (!finished) {
              const { value, done } = await reader.read();
              if (done) {
                break;
              }
              buffer += decoder.decode(value, { stream: true });
              const lines = buffer.split('\n');
              buffer = lines.pop();
              lines.filter((line) => line.trim()).forEach((line) => {
                const event = JSON.parse(line);
                if (event.type === 'text') {
                  answer.parentElement.classList.remove('is-pending');
                  streamed += event.text;
                  answer.textContent = streamed;
                }
                else if (event.type === 'done') {
                  answer.parentElement.classList.remove('is-pending');
                  answer.textContent = event.answer;
                  if (!event.covered) {
                    answer.parentElement.classList.add('is-not-covered');
                  }
                  addSources(answer, event.sources);
                  history.push({ role: 'user', text }, { role: 'assistant', text: event.answer });
                  history = history.slice(-12);
                  finished = true;
                }
                else if (event.type === 'error') {
                  throw new Error(event.message);
                }
              });
            }
          }
          catch (error) {
            answer.parentElement.classList.remove('is-pending');
            answer.parentElement.classList.add('is-error');
            answer.textContent = error.message;
          }
          finally {
            submit.disabled = false;
            question.focus();
          }
        }

        form.addEventListener('submit', (event) => {
          event.preventDefault();
          const text = question.value.trim();
          if (text && !submit.disabled) {
            question.value = '';
            ask(text);
          }
        });

        // Enter sends, Shift+Enter adds a new line.
        question.addEventListener('keydown', (event) => {
          if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            form.requestSubmit();
          }
        });

        root.querySelectorAll('[data-example]').forEach((button) => {
          button.addEventListener('click', () => {
            if (!submit.disabled) {
              ask(button.textContent.trim());
            }
          });
        });

        root.querySelector('[data-reset]').addEventListener('click', () => {
          history = [];
          messages.replaceChildren();
          question.focus();
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
