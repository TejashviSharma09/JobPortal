import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
void i18n.use(initReactI18next).init({
  lng: 'en',
  fallbackLng: 'en',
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
