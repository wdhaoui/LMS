import React from 'react'
import get from 'lodash/get'
import {PropTypes as T, implementPropTypes} from '#/main/app/prop-types'
import {trans} from '#/main/app/intl/translation'

import {FormContent} from '#/main/app/content/form/containers/content'
import {ItemEditor as ItemEditorTypes} from '#/plugin/exo/items/prop-types'
import {OpenItem as OpenItemTypes} from '#/plugin/exo/items/open/prop-types'

const hasAiCorrection = (item) => 'none' !== get(item, 'aiCorrection.mode', 'none')

const OpenEditor = (props) =>
  <FormContent
    className="open-editor"
    name={props.formName}
    definition={[
      {
        title: trans('general'),
        primary: true,
        fields: [
          {
            name: 'contentType',
            label: trans('expected_answer', {}, 'quiz'),
            type: 'choice',
            required: true,
            options: {
              noEmpty: true,
              condensed: true,
              choices: {
                text: trans('text'),
                code: trans('answer_code', {}, 'quiz')
              }
            }
          }, {
            name: '_restrictLength',
            label: trans('restrict_answer_length', {}, 'quiz'),
            type: 'boolean',
            onChange: (checked) => {
              if (checked) {
                props.update('maxLength', null) // force user to fill the field
              } else {
                props.update('maxLength', 0)
              }
            },
            linked: [
              {
                name: 'maxLength',
                type: 'number',
                label: trans('max_text_length'),
                required: true,
                displayed: (openItem) => openItem._restrictLength || 0 < openItem.maxLength
              }
            ]
          }
        ]
      }, {
        icon: 'fa fa-fw fa-robot',
        title: trans('ai_correction', {}, 'quiz'),
        primary: true,
        fields: [
          {
            name: 'aiCorrection.mode',
            label: trans('ai_correction_mode', {}, 'quiz'),
            type: 'choice',
            help: trans('ai_correction_mode_help', {}, 'quiz'),
            options: {
              noEmpty: true,
              choices: {
                none: trans('ai_correction_mode_none', {}, 'quiz'),
                suggestion: trans('ai_correction_mode_suggestion', {}, 'quiz'),
                auto: trans('ai_correction_mode_auto', {}, 'quiz')
              }
            },
            linked: [
              {
                name: 'aiCorrection.criteria',
                label: trans('ai_correction_criteria', {}, 'quiz'),
                type: 'string',
                help: trans('ai_correction_criteria_help', {}, 'quiz'),
                options: {long: true},
                displayed: hasAiCorrection
              }, {
                name: 'aiCorrection.modelAnswer',
                label: trans('ai_correction_model_answer', {}, 'quiz'),
                type: 'string',
                help: trans('ai_correction_model_answer_help', {}, 'quiz'),
                options: {long: true},
                displayed: hasAiCorrection
              }
            ]
          }
        ]
      }
    ]}
  />

implementPropTypes(OpenEditor, ItemEditorTypes, {
  item: T.shape(OpenItemTypes.propTypes).isRequired
})

export {
  OpenEditor
}
