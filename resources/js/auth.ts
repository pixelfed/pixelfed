function lockForm(form: HTMLFormElement) {
  form.dataset.submitting = '1'
  window.setTimeout(() => {
    form.querySelectorAll<HTMLButtonElement>('button[type=submit]').forEach((button) => {
      button.disabled = true
      button.setAttribute('aria-busy', 'true')
    })
    form.querySelectorAll<HTMLInputElement>('[data-otp]').forEach((input) => {
      input.readOnly = true
    })
  }, 0)
}

function bindReveal(toggle: HTMLButtonElement) {
  const input = document.getElementById(toggle.getAttribute('aria-controls') ?? '')
  if (!(input instanceof HTMLInputElement)) {
    return
  }

  const set = (visible: boolean) => {
    input.type = visible ? 'text' : 'password'
    toggle.setAttribute('aria-pressed', visible ? 'true' : 'false')
  }

  toggle.addEventListener('pointerdown', (event) => {
    event.preventDefault()
    set(true)
  })
  for (const name of ['pointerup', 'pointerleave', 'pointercancel', 'blur']) {
    toggle.addEventListener(name, () => set(false))
  }
  toggle.addEventListener('keydown', (event) => {
    if (event.key === ' ' || event.key === 'Enter') {
      event.preventDefault()
      set(true)
    }
  })
  toggle.addEventListener('keyup', (event) => {
    if (event.key === ' ' || event.key === 'Enter') {
      set(false)
    }
  })
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      set(false)
    }
  })
}

function bindOtp(input: HTMLInputElement) {
  input.addEventListener('input', () => {
    input.value = input.value.replace(/\D/g, '').slice(0, 6)
    const form = input.form
    if (input.value.length === 6 && form && !form.dataset.submitting) {
      lockForm(form)
      form.submit()
    }
  })
}

function bindLocale(select: HTMLSelectElement) {
  select.addEventListener('change', () => {
    const next = window.location.pathname + window.location.search
    window.location.assign(`/i/lang/${encodeURIComponent(select.value)}?next=${encodeURIComponent(next)}`)
  })
}

function bindCounter(field: HTMLTextAreaElement) {
  const counter = document.getElementById(field.dataset.counter ?? '')
  if (!counter) {
    return
  }
  const update = () => {
    counter.textContent = String(field.value.length)
  }
  field.addEventListener('input', update)
  update()
}

function prefillEmail() {
  const input = document.querySelector<HTMLInputElement>('input[data-prefill-email]')
  const email = new URLSearchParams(window.location.search).get('email')
  if (!input || !email || input.value) {
    return
  }
  input.value = email
  document.querySelector<HTMLInputElement>('input[type=password]')?.focus()
}

document.addEventListener('submit', (event) => {
  const form = event.target
  if (!(form instanceof HTMLFormElement)) {
    return
  }
  if (form.dataset.submitting) {
    event.preventDefault()
    return
  }
  if (form.hasAttribute('data-download')) {
    return
  }
  lockForm(form)
})

window.addEventListener('pageshow', (event) => {
  if (!event.persisted) {
    return
  }
  document.querySelectorAll<HTMLFormElement>('form[data-submitting]').forEach((form) => {
    delete form.dataset.submitting
    form.querySelectorAll<HTMLButtonElement>('button[type=submit]').forEach((button) => {
      button.disabled = false
      button.removeAttribute('aria-busy')
    })
    form.querySelectorAll<HTMLInputElement>('[data-otp]').forEach((input) => {
      input.readOnly = false
    })
  })
})

document.querySelectorAll<HTMLButtonElement>('[data-reveal]').forEach(bindReveal)
document.querySelectorAll<HTMLInputElement>('[data-otp]').forEach(bindOtp)
document.querySelectorAll<HTMLSelectElement>('[data-locale]').forEach(bindLocale)
document.querySelectorAll<HTMLTextAreaElement>('textarea[data-counter]').forEach(bindCounter)
prefillEmail()
