/** @type {import('tailwindcss').Config} */
export default {
  content: [
    "./resources/**/*.blade.php",
    "./resources/**/*.js",
    "./resources/**/*.vue",
    "./app/Livewire/**/*.php",
  ],
  theme: {
    extend: {
      colors: {
        sli: {
          50: '#f0f5fa',
          100: '#e1ecf5',
          200: '#c3d8eb',
          300: '#94bcde',
          400: '#5e9bce',
          500: '#387ebd',
          600: '#28639e',
          700: '#225080',
          800: '#1e436a',
          900: '#0f2b48', // Primary SLI Navy Blue
          950: '#0a1d31',
        }
      }
    },
  },
  plugins: [],
}
