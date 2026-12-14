/** @type {import('tailwindcss').Config} */
export default {
  content: ['./index.html', './src/**/*.{vue,js}'],
  darkMode: 'class',
  theme: {
    extend: {
      colors: { paper: '#EDF1EF', ink: '#10201F', enamel: '#F5B700', signal: '#D7263D', harbor: '#0B6E6E', night: '#0C1413', night2: '#15211F' },
      fontFamily: { sans: ['Bahnschrift', '"Segoe UI Variable Display"', '"Segoe UI"', 'system-ui', '-apple-system', 'Roboto', 'sans-serif'] },
    },
  },
  plugins: [],
}
