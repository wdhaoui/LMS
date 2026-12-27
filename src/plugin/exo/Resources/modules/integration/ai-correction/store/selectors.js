import {selectors as formSelectors} from '#/main/app/content/form/store/selectors'

const STORE_NAME = 'aiCorrection'

const parameters = (state) => formSelectors.originalData(formSelectors.form(state, STORE_NAME))

// the values of the form, even if they are not saved yet
const formData = (state) => formSelectors.data(formSelectors.form(state, STORE_NAME))

export const selectors = {
  STORE_NAME,
  parameters,
  formData
}
