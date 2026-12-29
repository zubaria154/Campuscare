import { describe, expect, it } from 'vitest'
import { readError } from '../src/api/errors'
import { buildTimeline, placeOf } from '../src/utils/issues'

describe('issue helpers', () => {
  it('shows reached, current and pending stages', () => {
    const steps = buildTimeline({
      status: 'acknowledged',
      history: [
        { new_status: 'submitted', created_at: '2026-12-01T09:00:00Z' },
        { new_status: 'acknowledged', created_at: '2026-12-01T10:00:00Z' },
      ],
    })
    expect(steps).toHaveLength(6)
    expect(steps[1]).toMatchObject({ at: '2026-12-01T10:00:00Z', current: true })
    expect(steps[2]).toMatchObject({ at: null, current: false })
  })

  it('joins the parts of a location', () => {
    expect(
      placeOf({ location_building: 'Library', location_floor: '2', location_room: 'Study' }),
    ).toBe('Library · Floor 2 · Study')
  })
})

describe('readError', () => {
  it('returns the first message for each field', () => {
    const error = {
      response: { status: 422, data: { message: 'M', errors: { title: ['A', 'B'] } } },
    }
    expect(readError(error)).toEqual({ message: 'M', fields: { title: 'A' } })
  })

  it('explains connection, rate limit and server errors', () => {
    expect(readError(new Error('Network Error')).message).toMatch(/connection/)
    expect(readError({ response: { status: 429 } }).message).toMatch(/Wait a minute/)
    expect(readError({ response: { status: 500 } }).message).toMatch(/our side/)
  })
})
