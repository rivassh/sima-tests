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
          brand: 'rgb(var(--sima-brand-rgb) / <alpha-value>)',
          'brand-soft': 'rgb(var(--sima-brand-soft-rgb) / <alpha-value>)',
          bg: 'rgb(var(--sima-bg-rgb) / <alpha-value>)',
          surface: 'rgb(var(--sima-surface-rgb) / <alpha-value>)',
          border: 'rgb(var(--sima-border-rgb) / <alpha-value>)',
          text: 'rgb(var(--sima-text-rgb) / <alpha-value>)',
          muted: 'rgb(var(--sima-muted-rgb) / <alpha-value>)',
          user: 'rgb(var(--sima-user-rgb) / <alpha-value>)',
          success: 'rgb(var(--sima-success-rgb) / <alpha-value>)',
          warning: 'rgb(var(--sima-warning-rgb) / <alpha-value>)',
          error: 'rgb(var(--sima-error-rgb) / <alpha-value>)',
        },
      },
      fontFamily: {
        sans: ['Vazirmatn', 'Segoe UI', 'system-ui', 'sans-serif'],
      },
    },
  },
  plugins: [],
}