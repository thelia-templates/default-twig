import { Controller } from '@hotwired/stimulus';

/**
 * The margin, the markup rate and the coefficient of a combination, under its price and its sale
 * price, computed again as the merchant types: shown only, never submitted. The cost comes from
 * the server (the reference cost of the combination, excluding taxes); without it the controller
 * is not rendered at all. Amounts are computed on whole millionths, as the core computes them.
 *
 * It also helps to set the price from the cost: a coefficient or a markup rate typed in the helper
 * fills the price field (still editable before saving), and a price or a sale price under the cost
 * shows a warning that blocks nothing. The helper fields have no name: they are never submitted.
 */
const SCALE = 1000000n;
const CENT = 10000n;
const HUNDRED = 100n * SCALE;

export default class extends Controller {
    static targets = ['price', 'salePrice', 'helperMode', 'helperValue', 'lossNotice'];

    static values = {
        cost: String,
        currency: String,
        priceSelector: String,
        salePriceSelector: String,
        onsaleSelector: String,
        markupLabel: String,
        coefficientLabel: String,
    };

    /** Fills the price from the cost and the target typed in the helper; a value that gives no price leaves it alone. */
    fromCost() {
        const price = this.priceInput;
        const cost = toMicro(this.costValue);
        const typed = toMicro(this.helperValueTarget.value);
        if (!price || cost === null || typed === null) {
            return;
        }

        let micro;
        if (this.helperModeTarget.value === 'markup_rate') {
            if (typed < 0n || typed >= HUNDRED) {
                return;
            }
            micro = ratio(cost * HUNDRED, HUNDRED - typed, 1n);
        } else {
            if (typed <= 0n) {
                return;
            }
            micro = ratio(cost * typed, SCALE, 1n);
        }

        const cents = ratio(micro, CENT, 1n);
        price.value = `${cents / 100n}.${String(cents % 100n).padStart(2, '0')}`;
        // The tax-included field and the margin follow as they do for a typed price.
        price.dispatchEvent(new Event('input', { bubbles: true }));
        price.dispatchEvent(new Event('blur'));
    }

    connect() {
        this.onEdit = (event) => {
            if (event.target === this.priceInput || event.target === this.salePriceInput || event.target === this.onsaleInput) {
                this.refresh();
            }
        };
        this.element.addEventListener('input', this.onEdit);
        this.element.addEventListener('change', this.onEdit);
        this.warnBelowCost();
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
        this.warnBelowCost();
        if (this.hasPriceTarget) {
            this.priceTarget.textContent = this.describe(this.priceInput?.value);
        }
        if (this.hasSalePriceTarget) {
            // The margin of the sale price is shown only while the combination is on promotion.
            this.salePriceTarget.textContent = this.onsaleInput?.checked ? this.describe(this.salePriceInput?.value) : '';
        }
    }

    /** A price or an active sale price under the cost: a warning, never a block. */
    warnBelowCost() {
        if (!this.hasLossNoticeTarget) {
            return;
        }
        const cost = toMicro(this.costValue);
        const price = toMicro(this.priceInput?.value);
        const salePrice = this.onsaleInput?.checked ? toMicro(this.salePriceInput?.value) : null;
        const loss = cost !== null && ((price !== null && price < cost) || (salePrice !== null && salePrice < cost));
        this.lossNoticeTarget.hidden = !loss;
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
