import { Controller } from '@hotwired/stimulus';

/**
 * Filter of the Configuration page.
 *
 * Every direct child of a `.bo-settings__grid` is one setting (the cards of the page and the
 * ones modules print), matched on its whole text (the title of its group, its title and its description), without accent or
 * case, every typed word having to be found. A group with no setting left is hidden, together
 * with its link in the summary. The result is announced in a polite live region. Without
 * JavaScript the search field stays hidden and every card stays visible.
 */
export default class extends Controller {
    static targets = ['search', 'field', 'group', 'summary', 'summaryItem', 'status', 'empty'];
    static values = { one: String, many: String, none: String };

    connect() {
        this.announceTimer = null;
        this.searchTarget.hidden = false;
    }

    disconnect() {
        window.clearTimeout(this.announceTimer);
    }

    filter() {
        const words = this.normalize(this.fieldTarget.value).split(/\s+/).filter(Boolean);
        const filtering = words.length > 0;
        let found = 0;

        this.groupTargets.forEach((group) => {
            let visibleInGroup = 0;
            const groupTitle = group.querySelector('.bo-settings__group-title')?.textContent ?? '';
            group.querySelectorAll('.bo-settings__grid > *').forEach((item) => {
                const text = this.normalize(`${groupTitle} ${item.textContent}`);
                const matches = words.every((word) => text.includes(word));
                item.hidden = !matches;
                if (matches) {
                    visibleInGroup += 1;
                }
            });
            found += visibleInGroup;

            const hideGroup = filtering && visibleInGroup === 0;
            group.hidden = hideGroup;
            this.summaryItemTargets
                .filter((entry) => entry.dataset.group === group.id)
                .forEach((entry) => { entry.hidden = hideGroup; });
        });

        this.emptyTarget.hidden = !(filtering && found === 0);
        this.summaryTargets.forEach((summary) => { summary.hidden = filtering && found === 0; });
        this.announce(filtering, found);
    }

    clearOnEscape(event) {
        if (event.key !== 'Escape' || this.fieldTarget.value === '') {
            return;
        }
        event.preventDefault();
        this.fieldTarget.value = '';
        this.filter();
    }

    announce(filtering, found) {
        window.clearTimeout(this.announceTimer);
        // Debounced: a screen reader should not read one message per keystroke.
        this.announceTimer = window.setTimeout(() => {
            if (!filtering) {
                this.statusTarget.textContent = '';
            } else if (found === 0) {
                this.statusTarget.textContent = this.noneValue;
            } else if (found === 1) {
                this.statusTarget.textContent = this.oneValue;
            } else {
                this.statusTarget.textContent = this.manyValue.replace('%count%', String(found));
            }
        }, 300);
    }

    normalize(text) {
        return text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
    }
}
