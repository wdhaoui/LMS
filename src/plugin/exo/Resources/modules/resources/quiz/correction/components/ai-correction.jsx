import React from 'react'
import {PropTypes as T} from 'prop-types'

import {trans} from '#/main/app/intl/translation'
import {CALLBACK_BUTTON} from '#/main/app/buttons'
import {Button} from '#/main/app/action/components/button'
import {Alert} from '#/main/app/components/alert'
import {Html} from '#/main/app/components/html'

import {AiError} from '#/plugin/exo/components/ai-error'

const TYPES = {
  pending: 'info',
  processing: 'info',
  suggested: 'info',
  applied: 'success',
  failed: 'warning'
}

/**
 * What the AI thinks about an answer (only for teachers).
 */
const AiCorrection = (props) =>
  <Alert
    className="mt-3 mb-0"
    type={props.needsReview ? 'warning' : TYPES[props.status]}
    icon="fa-robot"
    title={trans(`ai_correction_status_${props.status}`, {}, 'quiz')}
  >
    {['suggested', 'applied'].includes(props.status) &&
      <>
        {props.needsReview &&
          <p>{trans('ai_correction_needs_review', {}, 'quiz')}</p>
        }

        <p className="fw-bold">{trans('score', {}, 'quiz')} : {props.score} / {props.scoreMax}</p>

        {props.feedback &&
          <Html className="mb-3">{props.feedback}</Html>
        }

        {props.justification &&
          <details className="mb-3">
            <summary>{trans('ai_correction_justification', {}, 'quiz')}</summary>
            <p className="mb-0" style={{whiteSpace: 'pre-wrap'}}>{props.justification}</p>
          </details>
        }

        <Button
          className="btn btn-primary"
          type={CALLBACK_BUTTON}
          label={trans('ai_correction_use', {}, 'quiz')}
          callback={props.use}
        />
      </>
    }

    {'failed' === props.status &&
      <AiError code={props.errorCode} message={props.error} />
    }

    {['failed', 'processing'].includes(props.status) &&
      <Button
        className="btn btn-primary"
        type={CALLBACK_BUTTON}
        label={trans('ai_correction_restart', {}, 'quiz')}
        callback={props.restart}
      />
    }
  </Alert>

AiCorrection.propTypes = {
  status: T.string.isRequired,
  score: T.number,
  scoreMax: T.number.isRequired,
  feedback: T.string,
  justification: T.string,
  needsReview: T.bool,
  error: T.string,
  errorCode: T.string,
  use: T.func.isRequired,
  restart: T.func.isRequired
}

export {
  AiCorrection
}
