import React from 'react'
import {PropTypes as T} from 'prop-types'

import {trans} from '#/main/app/intl/translation'
import {HtmlInput} from '#/main/app/data/types/html/components/input'
import {Textarea} from '#/main/app/input/components/textarea'
import {getAnswerLength} from '#/plugin/exo/items/open/components/answer'

const OpenPlayer = (props) =>
  <div>
    {'code' === props.item.contentType ?
      <Textarea
        id={`open-${props.item.id}-data`}
        className="open-answer-code"
        value={props.answer}
        disabled={props.disabled}
        minRows={12}
        autoResize={true}
        spellCheck={false}
        autoCapitalize="off"
        aria-label={trans('answer_code', {}, 'quiz')}
        onChange={(value) => props.disabled ? false : props.onChange(value)}
      />
      :
      <HtmlInput
        id={`open-${props.item.id}-data`}
        value={props.answer}
        disabled={props.disabled}
        onChange={(value) => props.disabled ? false : props.onChange(value)}
      />
    }
    {0 < props.item.maxLength &&
      <div className="pull-right">
        {trans('remaining_characters', {}, 'quiz')} : {props.item.maxLength - getAnswerLength(props.answer, props.item.contentType)}
      </div>
    }
  </div>

OpenPlayer.propTypes = {
  item: T.shape({
    id: T.string.isRequired,
    contentType: T.string.isRequired,
    maxLength: T.number.isRequired
  }).isRequired,
  answer: T.string,
  disabled: T.bool.isRequired,
  onChange: T.func.isRequired
}

OpenPlayer.defaultProps = {
  answer: '',
  disabled: false
}

export {
  OpenPlayer
}
