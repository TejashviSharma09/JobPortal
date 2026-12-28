interface ChoiceGroupProps<T extends string> {
  label: string
  choices: readonly T[]
  value: T
  onChange: (value: T) => void
}

export function ChoiceGroup<T extends string>({ label, choices, value, onChange }: ChoiceGroupProps<T>) {
  return (
    <fieldset className="choices">
      <legend>{label}</legend>
      {choices.map(choice => (
        <button key={choice} type="button" className="choice" aria-pressed={choice === value} onClick={() => onChange(choice)}>
          {choice}
        </button>
      ))}
    </fieldset>
  )
}
