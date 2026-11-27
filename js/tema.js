(function () {
    const palettes = [
        {
            id: 'lila',
            background: '#F6F0FA', surface: '#FFFFFF', primary: '#9A78C4', hover: '#7E5FA8',
            secondary: '#E8C7DE', accent: '#F0E0EF', border: '#DED2E7', text: '#3C3345', muted: '#756A7C'
        },
        {
            id: 'oceano',
            background: '#EEF8FC', surface: '#FFFFFF', primary: '#6FB7DE', hover: '#478EBA',
            secondary: '#B8DDF2', accent: '#DCEEF8', border: '#C9E2EF', text: '#294657', muted: '#657D8C'
        },
        {
            id: 'menta',
            background: '#EEF8F3', surface: '#FFFFFF', primary: '#61B79A', hover: '#458F78',
            secondary: '#B8E0D0', accent: '#DCF0E7', border: '#CBE4D9', text: '#2D493F', muted: '#687F76'
        },
        {
            id: 'rosa',
            background: '#FCF3F0', surface: '#FFFDFC', primary: '#D98E98', hover: '#B86C77',
            secondary: '#EBC8C3', accent: '#F1E1D9', border: '#E5D2CC', text: '#4B3938', muted: '#806D6B'
        },
        {
            id: 'gris-morado',
            background: '#F1F1F5', surface: '#FFFFFF', primary: '#8D80B5', hover: '#6E6095',
            secondary: '#C8C2DA', accent: '#E5E1EF', border: '#D6D2DF', text: '#3A3945', muted: '#74717D'
        },
        {
            id: 'negro-lila',
            background: '#F0EFF4', surface: '#FFFFFF', primary: '#7560A6', hover: '#564482',
            secondary: '#BDB0DC', accent: '#E1DCEF', border: '#D1CCDE', text: '#292630', muted: '#67616F'
        },
        {
            id: 'tierra-crema',
            background: '#F7F0E7', surface: '#FFFDF9', primary: '#A97858', hover: '#80563E',
            secondary: '#D7B99F', accent: '#EEE0D0', border: '#E0D0BF', text: '#44362D', muted: '#7B695D'
        },
        {
            id: 'turquesa-coral',
            background: '#EDF9F9', surface: '#FFFFFF', primary: '#20B5B9', hover: '#138D91',
            secondary: '#F19A92', accent: '#D8F0EE', border: '#C5E4E2', text: '#29464A', muted: '#668084'
        }
    ];

    const storageKey = 'vrvision-paleta';
    const paletteMap = new Map(palettes.map(palette => [palette.id, palette]));

    function getSavedPalette() {
        try {
            const saved = localStorage.getItem(storageKey);
            return paletteMap.has(saved) ? saved : 'lila';
        } catch {
            return 'lila';
        }
    }

    function applyPalette(id, save = true) {
        const palette = paletteMap.get(id) || palettes[0];
        const root = document.documentElement;

        const values = {
            '--theme-background': palette.background,
            '--theme-surface': palette.surface,
            '--theme-primary': palette.primary,
            '--theme-hover': palette.hover,
            '--theme-secondary': palette.secondary,
            '--theme-accent': palette.accent,
            '--theme-border': palette.border,
            '--theme-text': palette.text,
            '--theme-muted': palette.muted,
            '--ink': palette.text,
            '--muted': palette.muted,
            '--blue': palette.secondary,
            '--blue-deep': palette.primary,
            '--pink': palette.secondary,
            '--pink-deep': palette.hover,
            '--cream': palette.background,
            '--paper': palette.surface,
            '--line': palette.border,
            '--shadow-color': 'rgba(55, 45, 65, 0.12)'
        };

        Object.entries(values).forEach(([name, value]) => root.style.setProperty(name, value));
        root.dataset.palette = palette.id;

        document.querySelectorAll('.palette-swatch').forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.palette === palette.id));
        });

        if (save) {
            try {
                localStorage.setItem(storageKey, palette.id);
            } catch {
                // La paleta permanece activa aunque el navegador bloquee localStorage.
            }
        }
    }

    // Aplicar antes de pintar la página para evitar un cambio brusco de color.
    applyPalette(getSavedPalette(), false);

    document.addEventListener('click', event => {
        const button = event.target.closest('button.palette-swatch');
        if (!button || button.disabled) return;
        const id = button.getAttribute('data-palette');
        if (!id || !paletteMap.has(id)) return;
        event.preventDefault();
        applyPalette(id, true);
    }, { passive: false });

    document.addEventListener('DOMContentLoaded', () => {
        applyPalette(getSavedPalette(), false);
    });
})();
