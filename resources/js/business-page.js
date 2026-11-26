// The owner's booking page: where it will live, and handing its link out.
//
// slugPreview mirrors Str::slug() closely enough to show the address while the
// owner types the business name (H-nexoagenda-04: the page used to appear at an
// address nobody had been shown). The server still decides the final slug — it
// adds a number when the address is taken — and Settings lets the owner change
// it while the page is a draft.
//
// sharePage backs "Copy link" and, where the browser has it, the native share
// sheet (H-nexoagenda-15). Without JavaScript the link is still there to select.
export function slugify(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/@/g, '-at-')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('slugPreview', (initial = '') => ({
        name: initial,

        get slug() {
            return slugify(this.name) || 'negocio';
        },
    }));

    window.Alpine.data('sharePage', (url, title) => ({
        copied: false,
        canShare: typeof navigator !== 'undefined' && typeof navigator.share === 'function',

        async copy() {
            try {
                await navigator.clipboard.writeText(url);
            } catch {
                // No clipboard (an old browser, or not a secure origin): select
                // the visible link so a long-press or Ctrl+C still works.
                const range = document.createRange();
                range.selectNodeContents(this.$refs.link);
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);

                return;
            }

            this.copied = true;
            setTimeout(() => (this.copied = false), 2500);
        },

        async share() {
            try {
                await navigator.share({ title, url });
            } catch {
                // Dismissed by the person, or blocked: nothing to undo.
            }
        },
    }));
});
