import React, {useEffect} from 'react'
import {PropTypes as T} from 'prop-types'
import isEmpty from 'lodash/isEmpty'

import {trans} from '#/main/app/intl/translation'
import {Alert} from '#/main/app/components/alert'
import {ContentLoader} from '#/main/app/content/components/loader'
import {ContentInfoBlocks} from '#/main/app/content/components/info-block'
import {FormData} from '#/main/app/content/form/containers/data'
import {PageContent, PageSection} from '#/main/app/page'
import {ToolPage} from '#/main/core/tool'

import {ConnectionTest} from '#/plugin/exo/integration/ai-correction/components/connection-test'
import {selectors} from '#/plugin/exo/integration/ai-correction/store'

const count = (statistics, statuses, property = 'total') => statistics
  .filter(row => isEmpty(statuses) || statuses.includes(row.status))
  .reduce((total, row) => total + Number(row[property] || 0), 0)

const AiCorrectionTool = (props) => {
  useEffect(() => {
    props.fetchParameters()
  }, [])

  const loaded = !isEmpty(props.parameters)
  const statistics = props.parameters.statistics || []

  return (
    <ToolPage title={trans('ai_correction', {}, 'integration')}>
      {!loaded &&
        <ContentLoader size="lg" />
      }

      {loaded &&
        <PageContent>
          <PageSection size="lg" className="my-4">
            <Alert type={props.parameters.configured ? 'success' : 'warning'}>
              {trans(props.parameters.configured ? 'ai_correction_configured' : 'ai_correction_not_configured', {}, 'quiz')}
            </Alert>

            <ConnectionTest
              disabled={!props.parameters.configured}
              model={props.formData.model}
              effort={props.formData.effort}
              test={props.test}
            />

            <ContentInfoBlocks
              className="my-4"
              items={[
                {
                  icon: 'fa fa-hourglass-half',
                  label: trans('ai_correction_count_waiting', {}, 'quiz'),
                  value: count(statistics, ['pending', 'processing'])
                }, {
                  icon: 'fa fa-user-check',
                  label: trans('ai_correction_count_suggested', {}, 'quiz'),
                  value: count(statistics, ['suggested'])
                }, {
                  icon: 'fa fa-circle-check',
                  label: trans('ai_correction_count_done', {}, 'quiz'),
                  value: count(statistics, ['applied', 'reviewed'])
                }, {
                  icon: 'fa fa-triangle-exclamation',
                  label: trans('ai_correction_count_failed', {}, 'quiz'),
                  value: count(statistics, ['failed'])
                }, {
                  icon: 'fa fa-coins',
                  label: trans('ai_correction_count_tokens', {}, 'quiz'),
                  value: `${count(statistics, [], 'inputTokens')} / ${count(statistics, [], 'outputTokens')}`
                }
              ]}
            />

            <FormData
              name={selectors.STORE_NAME}
              target={['apiv2_ai_correction_parameters_update']}
              buttons={true}
              definition={[
                {
                  title: trans('general'),
                  primary: true,
                  fields: [
                    {
                      name: 'enabled',
                      type: 'boolean',
                      label: trans('ai_correction_enabled', {}, 'quiz'),
                      help: trans('ai_correction_enabled_help', {}, 'quiz')
                    }, {
                      name: 'model',
                      type: 'string',
                      label: trans('ai_correction_model', {}, 'quiz'),
                      help: trans('ai_correction_model_help', {}, 'quiz'),
                      required: true
                    }, {
                      name: 'effort',
                      type: 'choice',
                      label: trans('ai_correction_effort', {}, 'quiz'),
                      help: trans('ai_correction_effort_help', {}, 'quiz'),
                      required: true,
                      options: {
                        noEmpty: true,
                        condensed: true,
                        choices: {
                          low: trans('ai_correction_effort_low', {}, 'quiz'),
                          medium: trans('ai_correction_effort_medium', {}, 'quiz'),
                          high: trans('ai_correction_effort_high', {}, 'quiz')
                        }
                      }
                    }
                  ]
                }
              ]}
            />
          </PageSection>
        </PageContent>
      }
    </ToolPage>
  )
}

AiCorrectionTool.propTypes = {
  parameters: T.shape({
    configured: T.bool,
    statistics: T.arrayOf(T.shape({
      status: T.string.isRequired,
      total: T.number.isRequired
    }))
  }),
  formData: T.shape({
    model: T.string,
    effort: T.string
  }),
  fetchParameters: T.func.isRequired,
  test: T.func.isRequired
}

AiCorrectionTool.defaultProps = {
  parameters: {},
  formData: {}
}

export {
  AiCorrectionTool
}
