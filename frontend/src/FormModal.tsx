import { useEffect, useRef, type FormEvent, type ReactNode } from 'react'

type FormModalProps = {
  title: string
  description: string
  onClose: () => void
  onSubmit: (event: FormEvent<HTMLFormElement>) => void
  submitLabel: string
  busy?: boolean
  error?: string
  children: ReactNode
}

export default function FormModal({
  title,
  description,
  onClose,
  onSubmit,
  submitLabel,
  busy = false,
  error,
  children,
}: FormModalProps) {
  const dialog = useRef<HTMLDialogElement>(null)

  useEffect(() => {
    dialog.current?.showModal()
  }, [])

  return (
    <dialog
      ref={dialog}
      className="form-dialog"
      aria-labelledby="form-dialog-title"
      onClose={onClose}
      onClick={(event) => {
        if (event.target === event.currentTarget) {
          dialog.current?.close()
        }
      }}
    >
      <form className="entity-form" onSubmit={onSubmit}>
        <header className="form-dialog-header">
          <div>
            <p className="eyebrow">Workspace settings</p>
            <h2 id="form-dialog-title">{title}</h2>
            <p className="form-description">{description}</p>
          </div>
          <button
            className="icon-button"
            type="button"
            aria-label="Close form"
            onClick={() => dialog.current?.close()}
          >
            ×
          </button>
        </header>

        <div className="form-dialog-body">
          {error && <p className="form-error" role="alert">{error}</p>}
          {children}
        </div>

        <footer className="form-dialog-footer">
          <button className="button-secondary" type="button" disabled={busy} onClick={() => dialog.current?.close()}>
            Cancel
          </button>
          <button className="button-primary" type="submit" disabled={busy}>
            {busy ? 'Saving…' : submitLabel}
          </button>
        </footer>
      </form>
    </dialog>
  )
}
