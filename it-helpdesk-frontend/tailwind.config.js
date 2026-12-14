/** @type {import('tailwindcss').Config} */

// "Ember" light theme: warm neutral surfaces with one deep-red accent.
// The stock gray and red scales are re-pointed here, so every existing
// `gray-*` / `red-*` / `brand-*` utility picks the theme up without edits.
// The "Mist" dark palette lives in src/assets/main.css.
const ember = {
  50: '#fbeeec', // accent tint (active nav, soft badges)
  100: '#f7dcd8',
  200: '#efbab4',
  300: '#e48f86',
  400: '#d9655a',
  500: '#cb3a30',
  600: '#b8231c', // accent
  700: '#9c1c16', // hover / text on tint
  800: '#7f1712',
  900: '#65130f',
  DEFAULT: '#b8231c',
}

export default {
  content: ['./index.html', './src/**/*.{vue,js,ts,jsx,tsx}'],
  darkMode: 'class',
  theme: {
    extend: {
      colors: {
        brand: ember,
        red: ember,
        gray: {
          50: '#faf9f7', // hover / table header
          100: '#f6f5f2', // page background
          200: '#e8e5df', // hairline border
          300: '#d6d2ca', // control border
          400: '#a8a29e', // muted text
          500: '#78716c',
          600: '#57534e', // secondary text
          700: '#44403c',
          800: '#292524',
          900: '#1c1917', // primary text
          950: '#131110',
        },
      },
      // Keep text-xs and component styles using @apply on the same scale.
      fontSize: {
        xs: ['var(--caption-size, 0.75rem)', 'var(--caption-leading, 1rem)'],
      },
      fontFamily: {
        // System stack only: no external font requests, good CJK fallbacks.
        sans: [
          'Inter',
          'Segoe UI',
          '-apple-system',
          'BlinkMacSystemFont',
          'PingFang SC',
          'Microsoft YaHei',
          'Helvetica Neue',
          'Arial',
          'sans-serif',
        ],
      },
      borderRadius: {
        card: '12px',
        btn: '8px',
        input: '8px',
        '2xl': '12px',
      },
      boxShadow: {
        soft: '0 1px 2px rgba(28,25,23,0.04), 0 10px 24px -14px rgba(28,25,23,0.14)',
        'soft-lg': '0 1px 2px rgba(28,25,23,0.05), 0 16px 32px -16px rgba(28,25,23,0.20)',
      },
    },
  },
  plugins: [],
}
