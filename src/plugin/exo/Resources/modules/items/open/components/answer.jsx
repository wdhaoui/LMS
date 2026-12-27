import React from 'react'
import {PropTypes as T} from 'prop-types'
import classes from 'classnames'

import {Html} from '#/main/app/components/html'

/**
 * Displays the answer to an open question.
 * The code is a plain text, it must never be interpreted as HTML.
 */
const OpenAnswer = (props) => 'code' === props.contentType ?
  <pre className={classes('open-answer-code', props.className)}><code>{props.children}</code></pre>
  :
  <Html className={props.className}>{props.children}</Html>

OpenAnswer.propTypes = {
  className: T.string,
  contentType: T.string,
  children: T.string
}

/**
 * Counts the characters written by the user (without the formatting).
 */
const getAnswerLength = (answer, contentType) => 'code' === contentType ?
  answer.length
  :
  answer.replace('&nbsp;', ' ').replace(/<[^>]*>/g, '').length

export {
  OpenAnswer,
  getAnswerLength
}
