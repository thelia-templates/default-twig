import { Controller } from '@hotwired/stimulus';
import { Modal } from 'bootstrap';

/**
 * Turns the "bulk actions" dropdown into an action trigger: direct actions
 * submit their hidden form (after a confirm for the destructive one), "edit"
 * opens the bulk edit modal and an action with a modal of its own (data-bulk-modal) opens it. The select resets itself so the same action can be
 * replayed on a new selection.
 */
export default class extends Controller {
    static values = {
        modal: { type: String, default: '#product-bulk-edit-modal' },
        confirmDelete: { type: String, default: '' },
    };

    run(event) {
        const action = event.currentTarget.value;
        event.currentTarget.value = '';

        if (action === '') {
            return;
        }

        if (action === 'edit') {
            const modalEl = document.querySelector(this.modalValue);
            if (modalEl) {
                (Modal.getInstance(modalEl) ?? new Modal(modalEl)).show();
            }

            return;
        }

        // A modal of its own, named by the action (the price from the cost asks for a target first).
        const actionModal = document.querySelector(`[data-bulk-modal="${action}"]`);
        if (actionModal) {
            (Modal.getInstance(actionModal) ?? new Modal(actionModal)).show();

            return;
        }

        if (action === 'delete') {
            const message = this.confirmDeleteValue || 'Delete the selected products?';
            if (!window.confirm(message)) {
                return;
            }
        }

        const form = document.querySelector(`form[data-bulk-form="${action}"]`);
        form?.requestSubmit();
    }
}
