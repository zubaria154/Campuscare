import { Server } from 'socket.io'
import { createClient } from 'redis'

const redis = createClient({ url: 'redis://redis:6379' })
const subscriber = redis.duplicate()
for (const client of [redis, subscriber]) client.on('error', (e) => console.error(e.message))
await Promise.all([redis.connect(), subscriber.connect()])
const io = new Server({
  transports: ['websocket'],
  serveClient: false,
  maxHttpBufferSize: 4096,
  allowRequest(req, done) {
    try {
      done(null, new URL(req.headers.origin).host === req.headers.host)
    } catch {
      done(null, false)
    }
  },
})
io.use(async (socket, next) => {
  const key = socket.handshake.auth?.ticket
  if (typeof key !== 'string' || !/^[a-f0-9]{64}$/.test(key))
    return next(new Error('Sign in required'))
  try {
    const id = await redis.getDel('campus:ticket:' + key)
    if (!id || !/^\d+$/.test(id)) return next(new Error('Ticket expired'))
    socket.data.room = 'account:' + id
    next()
  } catch {
    next(new Error('Live updates unavailable'))
  }
})
io.on('connection', (socket) => {
  socket.join(socket.data.room)
  const expiry = setTimeout(() => socket.disconnect(true), 15 * 60 * 1000)
  socket.on('disconnect', () => clearTimeout(expiry))
})
await subscriber.subscribe('campus:updates', (raw) => {
  const { recipients } = JSON.parse(raw)
  for (const id of recipients) io.to('account:' + id).emit('changed')
})
io.listen(6001)
