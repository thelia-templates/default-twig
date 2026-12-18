import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['root', 'node', 'children', 'alert', 'alertText'];

    static values = {
        moveUrl: String,
        token: String,
        failureMessage: String,
    };

    connect() {
        this.boundOnDragStart = this.onDragStart.bind(this);
        this.boundOnDragOver = this.onDragOver.bind(this);
        this.boundOnDragLeave = this.onDragLeave.bind(this);
        this.boundOnDrop = this.onDrop.bind(this);
        this.boundOnDragEnd = this.onDragEnd.bind(this);

        this.attachDragHandlers();
    }

    attachDragHandlers() {
        this.nodeTargets.forEach((node) => {
            node.addEventListener('dragstart', this.boundOnDragStart);
            node.addEventListener('dragover', this.boundOnDragOver);
            node.addEventListener('dragleave', this.boundOnDragLeave);
            node.addEventListener('drop', this.boundOnDrop);
            node.addEventListener('dragend', this.boundOnDragEnd);
        });

        if (this.hasRootTarget) {
            this.rootTarget.addEventListener('dragover', this.boundOnDragOver);
            this.rootTarget.addEventListener('dragleave', this.boundOnDragLeave);
            this.rootTarget.addEventListener('drop', this.boundOnDrop);
        }
    }

    toggle(event) {
        const node = event.currentTarget.closest('[data-bo-category-tree-target="node"]');
        if (!node) {
            return;
        }
        const children = node.querySelector(':scope > [data-bo-category-tree-target="children"]');
        if (!children) {
            return;
        }
        const chevron = event.currentTarget.querySelector('.bo-category-tree__chevron');
        const collapsed = children.classList.toggle('d-none');
        if (chevron) {
            chevron.classList.toggle('bi-chevron-down', !collapsed);
            chevron.classList.toggle('bi-chevron-right', collapsed);
        }
    }

    onDragStart(event) {
        // The nodes are nested: without this, the node of the parent category hears the same
        // event after the dragged one and takes its place, and the parent is what gets moved.
        event.stopPropagation();
        this.draggedId = event.currentTarget.dataset.categoryId;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', this.draggedId);
        event.currentTarget.classList.add('opacity-50');
    }

    onDragOver(event) {
        event.preventDefault();
        event.stopPropagation();
        event.dataTransfer.dropEffect = 'move';
        const target = this.findDropTarget(event.currentTarget);
        if (target) {
            target.classList.add('bo-category-tree__drop-target');
        }
    }

    onDragLeave(event) {
        const target = this.findDropTarget(event.currentTarget);
        if (target) {
            target.classList.remove('bo-category-tree__drop-target');
        }
    }

    async onDrop(event) {
        event.preventDefault();
        event.stopPropagation();

        const droppedOn = event.currentTarget;
        this.clearDropTargets();

        if (!this.draggedId) {
            return;
        }

        let newParentId = '0';
        if (droppedOn.dataset.bocategorytreeTarget === 'root' || droppedOn.matches('[data-bo-category-tree-target="root"]')) {
            newParentId = '0';
        } else if (droppedOn.dataset.categoryId) {
            newParentId = droppedOn.dataset.categoryId;
        }

        if (String(newParentId) === String(this.draggedId)) {
            return;
        }

        const formData = new FormData();
        formData.append('category_id', this.draggedId);
        formData.append('new_parent_id', newParentId);
        formData.append('position', '0');
        formData.append('_token', this.tokenValue || '');

        this.dismissAlert();

        try {
            const response = await fetch(this.moveUrlValue, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: formData,
            });
            if (response.ok) {
                window.location.reload();
                return;
            }
            this.showAlert(await this.messageOf(response));
        } catch (e) {
            this.showAlert(this.failureMessageValue);
        }
    }

    async messageOf(response) {
        try {
            const body = await response.json();
            if (body && typeof body.error === 'string' && body.error !== '') {
                return body.error;
            }
        } catch (e) {
            // not a JSON answer: the generic message below says what happened
        }

        return this.failureMessageValue;
    }

    showAlert(message) {
        if (!this.hasAlertTarget) {
            return;
        }
        this.alertTextTarget.textContent = message;
        this.alertTarget.classList.remove('d-none');
    }

    dismissAlert() {
        if (this.hasAlertTarget) {
            this.alertTarget.classList.add('d-none');
        }
    }

    onDragEnd(event) {
        event.stopPropagation();
        event.currentTarget.classList.remove('opacity-50');
        this.clearDropTargets();
        this.draggedId = null;
    }

    findDropTarget(element) {
        if (element.matches('[data-bo-category-tree-target="node"], [data-bo-category-tree-target="root"]')) {
            return element;
        }
        return null;
    }

    clearDropTargets() {
        this.element.querySelectorAll('.bo-category-tree__drop-target').forEach((el) => {
            el.classList.remove('bo-category-tree__drop-target');
        });
    }
}
