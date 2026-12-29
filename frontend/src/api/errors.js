const messages = {
  401: 'Your session has ended. Sign in again to continue.',
  403: 'Your account does not have access to this.',
  404: 'We could not find that. It may have been removed.',
  413: 'The photo is too large to upload.',
  429: 'Too many requests. Wait a minute, then try again.',
}

/** Turns an Axios error into one message plus the first error for each field. */
export function readError(error) {
  const response = error.response
  if (!response) {
    return { message: 'We could not reach CampusCare. Check your connection.', fields: {} }
  }
  if (response.status === 422) {
    const fields = Object.fromEntries(
      Object.entries(response.data?.errors ?? {}).map(([key, list]) => [key, [list].flat()[0]]),
    )
    return { message: response.data?.message ?? 'Check the form and try again.', fields }
  }
  return {
    message: messages[response.status] ?? 'Something went wrong on our side. Try again shortly.',
    fields: {},
  }
}
