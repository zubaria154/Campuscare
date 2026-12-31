// These limits match IssueRequest in the API, which has the final say.
const rules = {
  title: ['Enter a short title for the issue.', 100],
  description: ['Describe what is wrong.', 5000],
  category_id: ['Choose a category.'],
  location_building: ['Enter the building.', 255],
  location_floor: ['Enter the floor.', 255],
  location_room: ['Enter the room or area.', 255],
}

export const limitOf = (field) => rules[field][1]

export const emptyReport = () => ({
  title: '',
  description: '',
  category_id: '',
  priority: 'medium',
  location_building: '',
  location_floor: '',
  location_room: '',
})

/** Returns one message for each invalid field. */
export function validateReport(form) {
  const errors = {}
  for (const [field, [missing, limit]] of Object.entries(rules)) {
    const value = String(form[field] ?? '').trim()
    if (!value) errors[field] = missing
    else if (limit && value.length > limit) errors[field] = `Use ${limit} characters or fewer.`
  }
  return errors
}

export function toFormData(form, photo) {
  const data = new FormData()
  for (const [field, value] of Object.entries(form)) data.append(field, String(value).trim())
  if (photo) data.append('photo', photo.blob, 'photo.jpg')
  return data
}
