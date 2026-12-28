import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import { hi } from './hi'
const stored =
  typeof window !== 'undefined' ? window.localStorage.getItem('jobportal:locale') : null
const initial = stored === 'hi' ? 'hi' : 'en'
if (typeof document !== 'undefined') document.documentElement.lang = initial
void i18n.use(initReactI18next).init({
  lng: initial,
  fallbackLng: 'en',
  keySeparator: false,
  interpolation: { escapeValue: false },
  resources: {
    en: {
      translation: {
        jobs: 'Jobs',
        candidate: 'Candidate',
        recruiter: 'Recruiter',
        admin: 'Admin',
        login: 'Sign in',
        language: 'Language',
        explore: 'Explore jobs',
      },
    },
    hi: {
      translation: {
        ...hi,
        jobs: 'नौकरियाँ',
        candidate: 'उम्मीदवार',
        recruiter: 'भर्तीकर्ता',
        admin: 'प्रशासन',
        login: 'साइन इन',
        language: 'भाषा',
        explore: 'नौकरियाँ खोजें',
      },
    },
  },
})
export default i18n
