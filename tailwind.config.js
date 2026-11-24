/** @type {import('tailwindcss').Config} */
export default {
  content: [
    './resources/js/**/*.vue',
    './resources/js/**/*.js',
    './resources/**/*.blade.php',
  ],
  theme: {
    extend: {
      colors: {
        sima: {
          primary: '#c0392b',
          secondary: '#2c3e50',
          success: '#27ae60',
          warning: '#f39c12',
          error: '#e74c3c',
          neutral: '#6c757d',
        },
      },
      fontFamily: {
        sans: ['Vazirmatn', 'Segoe UI', 'system-ui', 'sans-serif'],
      },
    },
  },
  plugins: [],
}