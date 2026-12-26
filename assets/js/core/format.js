(function (global) {
    function pad(value) {
        return String(value).padStart(2, "0");
    }

    function formatDate(isoDate) {
        if (!isoDate) {
            return "";
        }
        const raw = String(isoDate).slice(0, 10);
        const parts = raw.split("-");
        if (parts.length !== 3) {
            return raw;
        }
        return pad(parts[2]) + "/" + pad(parts[1]) + "/" + parts[0];
    }

    function toIsoDate(displayDate) {
        const raw = String(displayDate || "").trim();
        const match = raw.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
        if (!match) {
            return raw;
        }
        return match[3] + "-" + match[2] + "-" + match[1];
    }

    function formatAmount(value, fractionDigits) {
        const digits = fractionDigits == null ? 2 : fractionDigits;
        const normalized = String(value == null ? "0" : value).trim().replace(",", ".");
        const negative = normalized.startsWith("-");
        const absolute = negative ? normalized.slice(1) : normalized;
        const pieces = absolute.split(".");
        const integerPart = pieces[0].replace(/^0+(?=\d)/, "") || "0";
        const decimalSource = (pieces[1] || "") + "0".repeat(digits);
        const decimalPart = decimalSource.slice(0, digits);
        const grouped = integerPart.replace(/\B(?=(\d{3})+(?!\d))/g, ".");
        return (negative ? "-" : "") + grouped + "," + decimalPart;
    }

    function parseAmountInput(value) {
        const raw = String(value || "").trim();
        if (raw === "") {
            return "";
        }
        const withoutThousands = raw.replace(/\./g, "").replace(",", ".");
        if (!/^-?\d+(\.\d+)?$/.test(withoutThousands)) {
            return "";
        }
        return withoutThousands;
    }

    function titleCase(value) {
        return String(value || "")
            .toLowerCase()
            .replace(/(^|\s|[-/])(\S)/g, function (_, sep, char) {
                return sep + char.toUpperCase();
            });
    }

    global.ContariaFormat = {
        formatDate: formatDate,
        toIsoDate: toIsoDate,
        formatAmount: formatAmount,
        parseAmountInput: parseAmountInput,
        titleCase: titleCase,
    };
})(window);
