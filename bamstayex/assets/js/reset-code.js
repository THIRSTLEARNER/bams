/* Segmented 4-digit reset-code entry for the forgot-password card.
   Progressive enhancement: without this file the boxes stay empty and the
   no-JS field (code_fallback) takes over; with it, boxes drive the hidden
   "code" input submitted to the server. */
(function () {
    var group = document.getElementById("fp-otp-group");
    var hidden = document.getElementById("fp-otp-value");
    if (!group || !hidden) return;

    var cells = Array.prototype.slice.call(group.querySelectorAll("[data-otp-cell]"));
    if (cells.length === 0) return;

    var sync = function () {
        hidden.value = cells.map(function (cell) { return cell.value; }).join("");
        group.classList.remove("is-invalid");
        group.removeAttribute("aria-invalid");
    };
    var focusCell = function (index) {
        var clamped = Math.max(0, Math.min(cells.length - 1, index));
        cells[clamped].focus();
        cells[clamped].select();
    };

    cells.forEach(function (cell, index) {
        cell.addEventListener("input", function () {
            var digits = cell.value.replace(/\D/g, "");
            cell.value = digits.slice(-1);
            cell.classList.toggle("is-filled", cell.value !== "");
            sync();
            if (cell.value !== "" && index < cells.length - 1) focusCell(index + 1);
        });
        cell.addEventListener("keydown", function (event) {
            if (event.key === "Backspace") {
                if (cell.value === "" && index > 0) {
                    focusCell(index - 1);
                } else {
                    cell.value = "";
                    cell.classList.remove("is-filled");
                }
                sync();
                return;
            }
            if (event.key === "ArrowLeft") { focusCell(index - 1); event.preventDefault(); }
            if (event.key === "ArrowRight") { focusCell(index + 1); event.preventDefault(); }
        });
        cell.addEventListener("paste", function (event) {
            event.preventDefault();
            var text = (event.clipboardData || window.clipboardData) ? (event.clipboardData || window.clipboardData).getData("text") : "";
            var digits = String(text).replace(/\D/g, "").slice(0, cells.length);
            cells.forEach(function (cellItem, j) {
                cellItem.value = digits[j] || "";
                cellItem.classList.toggle("is-filled", digits[j] !== undefined);
            });
            sync();
            focusCell(Math.min(digits.length, cells.length - 1));
        });
        cell.addEventListener("focus", function () { cell.select(); });
    });

    var form = hidden.closest("form");
    if (form) {
        form.addEventListener("submit", function (event) {
            sync();
            if (hidden.value.length !== cells.length) {
                event.preventDefault();
                group.classList.add("is-invalid");
                group.setAttribute("aria-invalid", "true");
                var firstEmpty = cells.findIndex(function (cell) { return cell.value === ""; });
                focusCell(firstEmpty === -1 ? 0 : firstEmpty);
            }
        });
    }
})();
