describe('Student report', () => {
  it('submits to MySQL, signs back in and finds the saved report by description and status', () => {
    cy.viewport(412, 915)
    cy.visit('/')
    cy.contains('button', 'Sign in').should('be.enabled')
    cy.get('input[type=email]').type('demo@example.org')
    cy.get('input[type=password]').type(Cypress.env('STUDENT_PASSWORD'), { log: false })
    cy.contains('button', 'Sign in').click()
    cy.contains('h1', 'Report an issue')
    cy.contains('option', 'Electrical').should('exist')
    const fields = { Title: 'AC in 301', Building: 'Block A', Floor: '3', 'Room or area': '301' }
    for (const [label, value] of Object.entries(fields)) {
      cy.contains('label', label).find('input').type(value)
    }
    cy.contains('label', 'Category').find('select').select('Electrical')
    cy.get('textarea').type('Warm air after ten minutes')
    cy.get('textarea').blur()
    const png = Cypress.Buffer.from(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
      'base64',
    )
    cy.get('input[type=file]').selectFile({
      contents: png,
      fileName: 'room.png',
      mimeType: 'image/png',
    })
    cy.get('img[alt="Selected photo"]').should('have.prop', 'naturalWidth', 1)
    cy.scrollTo('top', { ensureScrollable: false })
    cy.viewport(412, 915)
    // Observe the response in the browser without proxying the multipart request body.
    const submission = {}
    cy.window().then((win) => {
      const original = win.XMLHttpRequest.prototype.open
      win.XMLHttpRequest.prototype.open = function (method, url, ...rest) {
        if (method.toUpperCase() === 'POST' && String(url).endsWith('/api/v1/issues')) {
          this.addEventListener('load', () => {
            submission.status = this.status
            submission.error = this.status === 422 ? this.responseText : ''
          })
        }
        return original.call(this, method, url, ...rest)
      }
    })
    cy.contains('button', 'Submit report').click()
    cy.wrap(submission).should((result) => expect(result.status, result.error).to.eq(201))
    cy.contains('h1', 'AC in 301')
    cy.reload()
    cy.contains('h1', 'AC in 301')
    cy.contains('Block A · Floor 3 · 301')
    cy.contains('h2', 'Status history')
    cy.contains('button', 'Sign out').click()
    cy.contains('h1', 'CampusCare sign in')
    cy.get('input[type=email]').type('demo@example.org')
    cy.get('input[type=password]').type(Cypress.env('STUDENT_PASSWORD'), { log: false })
    cy.contains('button', 'Sign in').click()
    cy.contains('a', 'My reports').click()
    cy.contains('article', 'AC in 301')
    cy.get('input[type=search]').type('No such report')
    cy.contains('button', 'Apply filters').click()
    cy.contains('No reports found.')
    cy.get('input[type=search]').clear().type('Warm air')
    cy.get('button[aria-controls="filters"]').click()
    cy.contains('label', 'Status').find('select').select('Submitted')
    cy.contains('button', 'Apply filters').click()
    cy.contains('a', 'AC in 301').click()
    cy.contains('h2', 'Status history')
    cy.contains('li', 'submitted')
    cy.get('img[alt="Report attachment"]').should('have.prop', 'naturalWidth', 1)
    cy.contains('button', 'Delete report').should('not.exist')
    cy.contains('button', 'Edit report').click()
    cy.contains('label', 'Title').find('input').clear().type('Cooling failure in 301')
    cy.contains('button', 'Save changes').click()
    cy.contains('Report updated.')
    cy.reload()
    cy.contains('h1', 'Cooling failure in 301')
    cy.get('img[alt="Report attachment"]').should('have.prop', 'naturalWidth', 1)
    cy.contains('button', 'Sign out').click()
    cy.contains('h1', 'CampusCare sign in')
  })
})
