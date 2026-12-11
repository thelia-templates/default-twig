import { Controller } from '@hotwired/stimulus';

/**
 * The margin, the markup rate and the coefficient of a combination, under its price and its sale
 * price, computed again as the merchant types: shown only, never submitted. The cost comes from
 * the server (the reference cost of the combination, excluding taxes); without it the controller
 * is not rendered at all. Amounts are computed on whole millionths, as the core computes them.
 */
const SCALE = 1000000n;

export default class extends Controller {
    static targets = ['price', 'salePrice'];

    static values = {
        cost: String,
        currency: String,
        priceSelector: String,
        salePriceSelector: String,
        onsaleSelector: String,
        markupLabel: String,
        coefficientLabel: String,
    };

    connect() {
        this.onEdit = (event) => {
            if (event.target === this.priceInput || event.target === this.salePriceInput || event.target === this.onsaleInput) {
                this.refresh();
            }
        };
        this.element.addEventListener('input', this.onEdit);
        this.element.addEventListener('change', this.onEdit);
    }

    disconnect() {
        this.element.removeEventListener('input', this.onEdit);
        this.element.removeEventListener('change', this.onEdit);
    }

    get priceInput() {
        return this.element.querySelector(this.priceSelectorValue);
    }

    get salePriceInput() {
        return this.element.querySelector(this.salePriceSelectorValue);
    }

    get onsaleInput() {
        return this.element.querySelector(this.onsaleSelectorValue);
    }

    refresh() {
        if (this.hasPriceTarget) {
            this.priceTarget.textContent = this.describe(this.priceInput?.value);
        }
        if (this.hasSalePriceTarget) {
            // The margin of the sale price is shown only while the combination is on promotion.
            this.salePriceTarget.textContent = this.onsaleInput?.checked ? this.describe(this.salePriceInput?.value) : '';
        }
    }

    describe(typed) {
        const price = toMicro(typed);
        const cost = toMicro(this.costValue);
        if (price === null || cost === null) {
            return '';
        }

        const margin = price - cost;
        const locale = document.documentElement.lang || undefined;
        const parts = [new Intl.NumberFormat(locale, { style: 'currency', currency: this.currencyValue }).format(Number(margin) / 1e6)];
        const decimal = new Intl.NumberFormat(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        if (price !== 0n) {
            parts.push(`${this.markupLabelValue} ${decimal.format(Number(ratio(margin, price, 10000n)) / 100)} %`);
        }
        if (cost !== 0n) {
            parts.push(`${this.coefficientLabelValue} ${decimal.format(Number(ratio(price, cost, 100n)) / 100)}`);
        }

        return parts.join(' · ');
    }
}

/** A typed decimal ("12,5", "12.50") as whole millionths, null when it is not a number. */
function toMicro(text) {
    const match = /^\s*(-)?(\d+)(?:[.,](\d*))?\s*$/.exec(String(text ?? ''));
    if (!match) {
        return null;
    }
    const micro = BigInt(match[2]) * SCALE + BigInt((match[3] ?? '').slice(0, 6).padEnd(6, '0'));

    return match[1] ? -micro : micro;
}

/** numerator × multiplier / denominator, rounded half away from zero. */
function ratio(numerator, denominator, multiplier) {
    const negative = (numerator < 0n) !== (denominator < 0n);
    const n = (numerator < 0n ? -numerator : numerator) * multiplier;
    const d = denominator < 0n ? -denominator : denominator;
    const rounded = (2n * n + d) / (2n * d);

    return negative ? -rounded : rounded;
}
