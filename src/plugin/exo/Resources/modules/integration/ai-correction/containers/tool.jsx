import {connect} from 'react-redux'

import {withReducer} from '#/main/app/store/components/withReducer'

import {AiCorrectionTool as AiCorrectionToolComponent} from '#/plugin/exo/integration/ai-correction/components/tool'
import {actions, reducer, selectors} from '#/plugin/exo/integration/ai-correction/store'

const AiCorrectionTool = withReducer(selectors.STORE_NAME, reducer)(
  connect(
    (state) => ({
      parameters: selectors.parameters(state),
      formData: selectors.formData(state)
    }),
    (dispatch) => ({
      fetchParameters() {
        dispatch(actions.fetchParameters())
      },
      test(parameters, callback) {
        return dispatch(actions.test(parameters, callback))
      }
    })
  )(AiCorrectionToolComponent)
)

export {
  AiCorrectionTool
}
