'use strict';
const editor = document.getElementById('editor');
editor.addEventListener('paste', event => {
  event.preventDefault(); document.execCommand('insertText', false, event.clipboardData.getData('text/plain'));
});
editor.addEventListener('drop', event => event.preventDefault());
document.querySelectorAll('[data-editor-command]').forEach(button => button.addEventListener('click', () => {
  editor.focus(); document.execCommand(button.dataset.editorCommand, false, null);
}));
document.getElementById('content-form').addEventListener('submit', () => {
  document.getElementById('body-html').value = editor.innerHTML;
});
document.getElementById('preview-button').addEventListener('click', () => {
  const target = document.getElementById('preview-content'); target.replaceChildren();
  const title = document.createElement('h2'); title.textContent = document.querySelector('[name=title]').value;
  const message = document.createElement('p'); message.textContent = document.querySelector('[name=push_message]').value;
  const body = document.createElement('div'); body.textContent = editor.innerText;
  target.append(title, message, body); document.getElementById('preview').showModal();
});
document.getElementById('preview-close').addEventListener('click', () => document.getElementById('preview').close());
