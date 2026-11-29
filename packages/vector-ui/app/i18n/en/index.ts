import actions from './actions'
import audit from './audit'
import ai from './ai'
import common from './common'
import dashboard from './dashboard'
import fields from './fields'
import jobs from './jobs'
import list from './list'
import queues from './queues'
import record from './record'
import settings from './settings'
import shell from './shell'

/** English, the fallback for every other locale: one object per area of the UI. */
export default { common, shell, list, record, audit, actions, dashboard, jobs, queues, settings, fields, ai }
