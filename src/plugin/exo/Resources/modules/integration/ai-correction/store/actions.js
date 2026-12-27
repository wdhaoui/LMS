import {API_REQUEST} from '#/main/app/api'
import {actions as formActions} from '#/main/app/content/form/store/actions'

import {selectors} from '#/plugin/exo/integration/ai-correction/store/selectors'

const actions = {}

actions.fetchParameters = () => ({
  [API_REQUEST]: {
    url: ['apiv2_ai_correction_parameters'],
    silent: true,
    success: (data, dispatch) => dispatch(formActions.reset(selectors.STORE_NAME, data, false))
  }
})

actions.test = (parameters, callback) => ({
  [API_REQUEST]: {
    url: ['apiv2_ai_correction_test'],
    silent: true,
    request: {
      method: 'POST',
      body: JSON.stringify(parameters)
    },
    success: callback
  }
})

export {
  actions
}
