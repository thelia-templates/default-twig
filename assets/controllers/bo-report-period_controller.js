import { Controller } from '@hotwired/stimulus';

/**
 * The form of a scheduled report: the period only means something for an export that has a date
 * range. For the others the period row is hidden, and the note of the chosen export, when it has
 * one, is shown in its place (the overstock report takes its duration from a setting of the shop).
 */
export default class extends Controller {
    static targets = ['export', 'period', 'note'];

    connect() {
        this.sync();
    }

    sync() {
        const option = this.exportTarget.selectedOptions[0];
        const ranged = !option || option.value === '' || option.dataset.dateRange !== '0';
        const note = option && option.dataset.periodNote ? option.dataset.periodNote : '';

        this.periodTarget.hidden = !ranged;
        this.noteTarget.textContent = note;
        this.noteTarget.hidden = ranged || note === '';
    }
}
