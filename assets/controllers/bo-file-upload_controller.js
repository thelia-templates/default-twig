import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['input', 'status', 'list'];

    static values = {
        saveUrl: String,
        listUrl: String,
        token: String,
        uploadingLabel: String,
        errorLabel: String,
        closeLabel: String,
    };

    connect() {
        this.refresh();
    }

    async submit(event) {
        event.preventDefault();
        if (!this.hasInputTarget || !this.inputTarget.files || this.inputTarget.files.length === 0) {
            return;
        }

        const formData = new FormData();
        formData.append('file', this.inputTarget.files[0]);
        formData.append('_token', this.tokenValue);

        this.showStatus('uploading');
        try {
            const response = await fetch(this.saveUrlValue, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: formData,
            });
            if (!response.ok) {
                throw new Error(await this.messageOf(response));
            }
            this.inputTarget.value = '';
            this.showStatus('success');
            this.refresh();
        } catch (e) {
            this.showStatus('error', e.message);
        }
    }

    async refresh() {
        if (!this.listUrlValue || !this.hasListTarget) {
            return;
        }

        try {
            const response = await fetch(this.listUrlValue, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
            });
            if (response.ok) {
                this.listTarget.innerHTML = await response.text();
            }
        } catch (e) {
            // silent
        }
    }

    async messageOf(response) {
        try {
            const body = await response.json();
            if (body && typeof body.error === 'string' && body.error !== '') {
                return body.error;
            }
        } catch (e) {
            // not a JSON answer: the generic label says what happened
        }

        return this.errorLabelValue;
    }

    showStatus(kind, message) {
        if (!this.hasStatusTarget) {
            return;
        }
        this.statusTarget.hidden = false;
        this.statusTarget.replaceChildren();

        if (kind === 'error') {
            // A refusal stays on the page until the administrator closes it: it says what to change.
            const text = document.createElement('span');
            text.textContent = message || this.errorLabelValue;
            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'btn-close';
            close.setAttribute('aria-label', this.closeLabelValue);
            close.addEventListener('click', () => {
                this.statusTarget.hidden = true;
            });
            this.statusTarget.className = 'alert alert-danger alert-dismissible small';
            this.statusTarget.append(text, close);

            return;
        }

        this.statusTarget.className = 'alert alert-info small';
        this.statusTarget.textContent = kind === 'uploading' ? this.uploadingLabelValue : '✓';

        if (kind !== 'uploading') {
            setTimeout(() => {
                this.statusTarget.hidden = true;
            }, 2000);
        }
    }
}
