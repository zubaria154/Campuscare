// Matches the limit in IssueCommentController, which has the final say.
export const COMMENT_LIMIT = 3000

const roles = { student: 'Reporter', staff: 'Maintenance', admin: 'Administrator' }
export const authorRole = (author) => roles[author.role] ?? author.role

/**
 * Groups comments into threads: one opening comment with its replies below, oldest first.
 * A reply to a reply joins the same thread, so long conversations stay readable on a phone.
 */
export function buildThreads(comments) {
  const threads = new Map()
  const threadOf = new Map()
  for (const comment of [...comments].sort((a, b) => a.id - b.id)) {
    const thread = threadOf.get(comment.parent_id)
    if (thread) thread.replies.push(comment)
    else threads.set(comment.id, { root: comment, replies: [] })
    threadOf.set(comment.id, thread ?? threads.get(comment.id))
  }
  return [...threads.values()]
}
