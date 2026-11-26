(function () {
    const palettes = [
        { id: 'lila', background: '#FAF3FD', surface: '#ECE0F8', primary: '#A87CE4', hover: '#8F63CE', active: '#A87CE4', secondary: '#E1BDF7', accent: '#E1BDF7', border: '#E8DAF0', text: '#1F2247', muted: '#686982' },
        { id: 'oceano', background: '#F2FCFE', surface: '#E7F7FD', primary: '#38AEDE', hover: '#208FC0', active: '#38AEDE', secondary: '#A1DDE7', accent: '#A1DDE7', border: '#D2EEF3', text: '#114060', muted: '#55798F' },
        { id: 'menta', background: '#EEF7EE', surface: '#F7FCF8', primary: '#639D85', hover: '#4F866F', active: '#639D85', secondary: '#CFEBD9', accent: '#CFEBD9', border: '#DCEBE0', text: '#103126', muted: '#527067' },
        { id: 'rosa', background: '#FCEFEB', surface: '#FDF9F6', primary: '#ED8B92', hover: '#D96F78', active: '#ED8B92', secondary: '#F6DBD2', accent: '#F6DBD2', border: '#F0DDD6', text: '#342220', muted: '#796360' },
        { id: 'lila-amarillo', background: '#F1F0FC', surface: '#F9F9FE', primary: '#9E86E3', hover: '#836BCC', active: '#9E86E3', secondary: '#D7CEF6', accent: '#F9EFB4', border: '#DED8ED', text: '#231F58', muted: '#746E9E' },
        { id: 'gris-rosa', background: '#F4F0EF', surface: '#FAF9F8', primary: '#E6A6AD', hover: '#D18D95', active: '#E6A6AD', secondary: '#BCBBC7', accent: '#E0D2D9', border: '#D8D5D5', text: '#25262E', muted: '#666972' },
        { id: 'coral-turquesa', background: '#F5F7F5', surface: '#FFFFFF', primary: '#F8988D', hover: '#E27F75', active: '#F8988D', secondary: '#4DD0D2', accent: '#91E6E4', border: '#DDE0DE', text: '#0D4954', muted: '#55838A' },
        { id: 'morado-agua', background: '#F0EEFC', surface: '#F8F7FE', primary: '#8D75BB', hover: '#7860A5', active: '#8D75BB', secondary: '#96D3D7', accent: '#D7CFF4', border: '#DDD9E9', text: '#1D1C4F', muted: '#555B83' },
        { id: 'terracota-beige', background: '#F8EDE3', surface: '#FCF7F1', primary: '#D88B6B', hover: '#BD7457', active: '#D88B6B', secondary: '#EABDA4', accent: '#F0DAC9', border: '#E6D2C4', text: '#392317', muted: '#806052' }
    ];
    const storageKey = 'vrvision-paleta';

    function getSavedPalette() {
        try {
            return localStorage.getItem(storageKey);
        } catch {
            return null;
        }
    }

    function applyPalette(id, save = true) {
        const palette = palettes.find((option) => option.id === id) || palettes[0];
        const root = document.documentElement;
        const values = {
            '--theme-background': palette.background,
            '--theme-surface': palette.surface,
            '--theme-primary': palette.primary,
            '--theme-hover': palette.hover,
            '--theme-active': palette.active,
            '--theme-secondary': palette.secondary,
            '--theme-accent': palette.accent,
            '--theme-border': palette.border,
            '--theme-text': palette.text,
            '--ink': palette.text,
            '--muted': palette.muted,
            '--blue': palette.secondary,
            '--blue-deep': palette.primary,
            '--pink': palette.accent,
            '--pink-deep': palette.hover,
            '--cream': palette.background,
            '--paper': palette.surface,
            '--line': palette.border
        };

        Object.entries(values).forEach(([name, value]) => root.style.setProperty(name, value));
        root.dataset.palette = palette.id;

        document.querySelectorAll('.palette-swatch').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.palette === palette.id));
        });

        if (save) {
            try {
                localStorage.setItem(storageKey, palette.id);
            } catch {
                // La paleta sigue aplicándose durante esta visita si el almacenamiento no está disponible.
            }
        }
    }

    applyPalette(getSavedPalette(), false);

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.palette-swatch').forEach((button) => {
            button.addEventListener('click', () => applyPalette(button.dataset.palette));
        });
        applyPalette(getSavedPalette(), false);
    });
})();