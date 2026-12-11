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
          50: '#edf7f0',
          100: '#d6edd9',
          200: '#b0ddb7',
          300: '#7ec48c',
          400: '#4da862',
          500: '#2d8d44',
          600: '#007c36', // Exact Corporate SLI Logo Green
          700: '#00672d',
          800: '#055125',
          900: '#064320',
          950: '#02240f',
        },
        khaki: {
          50: '#fbf9f5',
          100: '#f7f4ec',
          200: '#ede6d6',
          300: '#dfd4bc',
          400: '#cdbc9b',
          500: '#bca67e',
          600: '#a38a60',
          700: '#846e4c',
          800: '#6c593f',
          900: '#584935',
          950: '#32281c',
        }
      }
    },
  },
  plugins: [],
}
