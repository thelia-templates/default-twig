import { Controller } from '@hotwired/stimulus';

/**
 * One supplier group of the "To order" screen: the group checkbox checks or clears its lines, and
 * the total and what is left for free shipping follow the quantities checked. A line moved to
 * another supplier leaves the total of this one. The server computes the orders again on submit:
 * these figures are only a preview.
 *
 * Usage:
 *   <div data-controller="bo-replenishment-group" data-bo-replenishment-group-supplier-value="3"
 *        data-bo-replenishment-group-free-shipping-value="150" data-bo-replenishment-group-currency-value="EUR">
 *       <input type="checkbox" data-bo-replenishment-group-target="all" data-action="change->bo-replenishment-group#toggleAll">
 *       <tr data-bo-replenishment-group-target="line" data-price="4.5">
 *           <input type="checkbox" data-bo-replenishment-group-target="check">
 *           <input type="number" data-bo-replenishment-group-target="quantity">
 *           <select data-bo-replenishment-group-target="supplier">...</select>
 *       </tr>
 *       <strong data-bo-replenishment-group-target="total"></strong>
 *       <span data-bo-replenishment-group-target="remaining"></span>
 *   </div>
 */
export default class extends Controller {
    static targets = ['all', 'line', 'check', 'quantity', 'supplier', 'total', 'remaining'];

    static values = {
        supplier: Number,
        freeShipping: String,
        currency: String,
        locale: { type: String, default: 'en-US' },
    };

    connect() {
        this.refresh();
    }

    toggleAll(event) {
        const checked = event.currentTarget.checked;
        this.checkTargets.forEach((check) => { check.checked = checked; });
        this.refresh();
    }

    refresh() {
        let total = 0;
        let checkedCount = 0;

        this.lineTargets.forEach((line) => {
            const check = line.querySelector('[data-bo-replenishment-group-target="check"]');
            const quantity = line.querySelector('[data-bo-replenishment-group-target="quantity"]');
            const supplier = line.querySelector('[data-bo-replenishment-group-target="supplier"]');
            const price = parseFloat(line.dataset.price);

            if (!check || !check.checked) {
                return;
            }

            checkedCount += 1;

            if (supplier && Number(supplier.value) !== this.supplierValue) {
                return;
            }

            if (quantity && !Number.isNaN(price)) {
                total += (parseFloat(quantity.value) || 0) * price;
            }
        });

        if (this.hasAllTarget) {
            this.allTarget.checked = checkedCount > 0 && checkedCount === this.checkTargets.length;
            this.allTarget.indeterminate = checkedCount > 0 && checkedCount < this.checkTargets.length;
        }

        if (this.hasTotalTarget) {
            this.totalTarget.textContent = this.money(total);
        }

        if (this.hasRemainingTarget && '' !== this.freeShippingValue) {
            const left = Math.max(0, parseFloat(this.freeShippingValue) - total);
            this.remainingTarget.textContent = left > 0
                ? (this.remainingTarget.dataset.leftTemplate || '%amount% left').replace('%amount%', this.money(left))
                : (this.remainingTarget.dataset.reachedText || 'reached');
        }
    }

    money(amount) {
        if ('' === this.currencyValue) {
            return amount.toFixed(2);
        }

        return new Intl.NumberFormat(this.localeValue, { style: 'currency', currency: this.currencyValue }).format(amount);
    }
}
