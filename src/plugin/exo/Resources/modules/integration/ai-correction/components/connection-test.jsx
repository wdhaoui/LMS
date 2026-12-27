import React, {useEffect, useState} from 'react'
import {PropTypes as T} from 'prop-types'

import {trans} from '#/main/app/intl/translation'
import {Alert} from '#/main/app/components/alert'
import {Button} from '#/main/app/action/components/button'
import {CALLBACK_BUTTON} from '#/main/app/buttons'

import {AiError} from '#/plugin/exo/components/ai-error'

/**
 * Checks that the API accepts the key and the model.
 */
const ConnectionTest = (props) => {
  const [testing, setTesting] = useState(false)
  const [result, setResult] = useState(null)

  // the result is only valid for the tested values
  useEffect(() => setResult(null), [props.model, props.effort])

  return (
    <div className="mt-3" aria-live="polite">
      <Button
        className="btn btn-outline-primary"
        type={CALLBACK_BUTTON}
        icon={testing ? 'fa fa-fw fa-spinner fa-spin' : 'fa fa-fw fa-plug'}
        label={trans(testing ? 'ai_correction_test_running' : 'ai_correction_test', {}, 'quiz')}
        disabled={props.disabled || testing}
        callback={() => {
          setTesting(true)
          setResult(null)

          const stop = () => setTesting(false)
          props.test({model: props.model, effort: props.effort}, setResult).then(stop, stop)
        }}
      />

      {result &&
        <Alert
          className="mt-3 mb-0"
          type={result.success ? 'success' : 'danger'}
          title={trans(result.success ? 'ai_correction_test_success' : 'ai_correction_test_failure', {}, 'quiz')}
        >
          {!result.success &&
            <AiError code={result.errorCode} message={result.error} />
          }
        </Alert>
      }
    </div>
  )
}

ConnectionTest.propTypes = {
  disabled: T.bool,
  model: T.string,
  effort: T.string,
  test: T.func.isRequired
}

export {
  ConnectionTest
}
