const byStatus = {
  acknowledged: 'Report acknowledged',
  assigned: 'Report assigned',
  in_progress: 'Repair started',
  resolved: 'Report resolved',
  closed: 'Report closed',
}
const byType = {
  'issue.submitted': 'New report submitted',
  'issue.comment': 'New comment',
  'issue.feedback': 'Repair rated',
}

/** Describes a notification. The API sends only its type, issue number and status. */
export function notificationTitle({ type, data }) {
  if (type === 'issue.status') return byStatus[data.status] ?? 'Report updated'
  return byType[type] ?? 'Report updated'
}
