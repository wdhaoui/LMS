import React from 'react'
import {PropTypes as T} from 'prop-types'

import {trans} from '#/main/app/intl/translation'

/**
 * Explains an error of the AI, with the original message of the API (always in English) for support.
 */
const AiError = (props) =>
  <>
    {props.code &&
      <p className="mb-1">{trans(`ai_correction_error_${props.code}`, {}, 'quiz')}</p>
    }

    {props.message &&
      <p className="mb-2"><small>{trans('ai_correction_error_detail', {}, 'quiz')} : <code>{props.message}</code></small></p>
    }
  </>

AiError.propTypes = {
  code: T.string,
  message: T.string
}

export {
  AiError
}
