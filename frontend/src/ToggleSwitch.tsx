type ToggleSwitchProps = {
  label: string
  checked: boolean
  onChange: (checked: boolean) => void
  description?: string
  disabled?: boolean
  compact?: boolean
  card?: boolean
  wide?: boolean
}

export default function ToggleSwitch({
  label,
  checked,
  onChange,
  description,
  disabled = false,
  compact = false,
  card = false,
  wide = false,
}: ToggleSwitchProps) {
  const className = [
    'toggle-switch',
    compact && 'toggle-switch-compact',
    card && 'toggle-switch-card',
    wide && 'toggle-switch-wide',
  ].filter(Boolean).join(' ')

  return (
    <label className={className}>
      <input
        type="checkbox"
        role="switch"
        aria-label={compact ? label : undefined}
        checked={checked}
        disabled={disabled}
        onChange={(event) => onChange(event.target.checked)}
      />
      <span className="toggle-track" aria-hidden="true" />
      {!compact && (
        <span className="toggle-copy">
          <strong>{label}</strong>
          {description && <small>{description}</small>}
        </span>
      )}
    </label>
  )
}
