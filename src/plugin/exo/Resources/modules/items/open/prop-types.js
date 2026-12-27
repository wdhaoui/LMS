import {PropTypes as T} from 'prop-types'

import {SCORE_MANUAL} from '#/plugin/exo/scores/constants'

const OpenItem = {
  propTypes: {
    contentType: T.string.isRequired,
    solutions: T.array,
    maxLength: T.number,
    aiCorrection: T.shape({
      mode: T.oneOf(['none', 'suggestion', 'auto']),
      criteria: T.string,
      modelAnswer: T.string
    })
  },
  defaultProps: {
    contentType: 'text',
    score: {
      type: SCORE_MANUAL,
      max: 0
    },
    solutions: [],
    aiCorrection: {
      mode: 'none'
    }
  }
}

export {
  OpenItem
}
