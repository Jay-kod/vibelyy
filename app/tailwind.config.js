/** @type {import('tailwindcss').Config} */
export default {
  darkMode: 'class',
  content: [
    "./index.html",
    "./src/**/*.{vue,js,ts,jsx,tsx}",
  ],
  theme: {
    extend: {
      colors: {
        primary: {
          50: '#fef7ee',
          100: '#fdedd5',
          200: '#fbd7aa',
          300: '#f8ba74',
          400: '#f5933d',
          500: '#f37517', // Pikit orange/amber brand color
          600: '#e45a0e',
          700: '#bd420e',
          800: '#963513',
          900: '#792e13',
        }
      }
    },
  },
  plugins: [],
}
