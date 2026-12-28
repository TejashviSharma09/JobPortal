import { Button } from '@/components/ui/button'

interface ChoiceGroupProps<T extends string> {
  label: string
  choices: readonly T[]
  value: T
  onChange: (value: T) => void
}

export function ChoiceGroup<T extends string>({
  label,
  choices,
  value,
  onChange,
}: ChoiceGroupProps<T>) {
  return (
    <fieldset className="min-w-0 space-y-2">
      <legend className="text-sm font-medium">{label}</legend>
      <div className="flex flex-wrap gap-2">
        {choices.map((choice) => (
          <Button
            key={choice}
            type="button"
            size="sm"
            variant={choice === value ? 'default' : 'outline'}
            aria-pressed={choice === value}
            onClick={() => onChange(choice)}
          >
            {choice}
          </Button>
        ))}
      </div>
    </fieldset>
  )
}
