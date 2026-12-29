export const STATUSES = [
  ['submitted', 'Submitted'],
  ['acknowledged', 'Acknowledged'],
  ['assigned', 'Assigned'],
  ['in_progress', 'In Progress'],
  ['resolved', 'Resolved'],
  ['closed', 'Closed'],
]
export const PRIORITIES = [
  ['high', 'High'],
  ['medium', 'Medium'],
  ['low', 'Low'],
]

export const statusLabel = (value) => STATUSES.find(([key]) => key === value)?.[1] ?? value
export const priorityLabel = (value) => PRIORITIES.find(([key]) => key === value)?.[1] ?? value
export const issueCode = (id) => `CC-${id}`
export const placeOf = (issue) =>
  [issue.location_building, issue.location_floor, issue.location_room].filter(Boolean).join(' · ')

const formatter = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' })
export const formatTime = (value) => formatter.format(new Date(value))

/** Lists all six stages, with the time each one was reached. */
export function buildTimeline(issue) {
  const reached = Object.fromEntries(
    (issue.history ?? []).map((entry) => [entry.new_status, entry.created_at]),
  )
  return STATUSES.map(([key, label]) => ({
    key,
    label,
    at: reached[key] ?? null,
    current: key === issue.status,
  }))
}
