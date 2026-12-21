import { defineStore } from 'pinia'

// Which sections of the Plan vs Actual page are currently rendered.
// TcmsImportView keeps this in sync with its v-if conditions, and
// SimpleLayout reads it to show the sidebar section list (Step 3
// sections only appear once a grade file has been uploaded).
export const usePageSectionsStore = defineStore('pageSections', {
  state: () => ({
    visible: {
      upload: true,
      compare: false,
      emailDraft: false,
      exam: false,
      progress: false,
      studyPlan: false,
      loadHistory: true,
    },
  }),
  actions: {
    setVisible(key, value) {
      this.visible[key] = value
    },
    reset() {
      this.visible = {
        upload: true,
        compare: false,
        emailDraft: false,
        exam: false,
        progress: false,
        studyPlan: false,
        loadHistory: true,
      }
    },
  },
})
