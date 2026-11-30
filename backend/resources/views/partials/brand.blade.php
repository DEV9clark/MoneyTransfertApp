{{-- Charte NISI'S Transfert : couleurs relevées sur le logo (bleu #074A90, orange #EB740C). --}}
<link rel="icon" type="image/png" href="{{ asset('images/favicon.png') }}">
<script>
    const NISI_NAVY = {
        50: '#EEF4FB', 100: '#D6E4F4', 200: '#ADC8E8', 300: '#7AA4D6', 400: '#3F78BC',
        500: '#1A5CA6', 600: '#074A90', 700: '#063D77', 800: '#05305E', 900: '#04254A', 950: '#021A35',
    };
    const NISI_ORANGE = {
        50: '#FFF4EA', 100: '#FFE4CC', 200: '#FFC899', 300: '#FFA75C', 400: '#F88B2C',
        500: '#EB740C', 600: '#D2640A', 700: '#AE500B', 800: '#8C4110', 900: '#733710',
    };
    tailwind.config = {
        theme: {
            extend: {
                fontFamily: { sans: ['Inter', 'sans-serif'] },
                colors: {
                    // Boutons et accents : orange NISI'S
                    primary: { DEFAULT: NISI_ORANGE[500], ...NISI_ORANGE },
                    // Bleu NISI'S : remplace l'indigo et le violet utilisés dans les pages
                    navy: NISI_NAVY,
                    indigo: NISI_NAVY,
                    purple: NISI_ORANGE,
                    dark: NISI_NAVY[900],
                },
            },
        },
    };
</script>
