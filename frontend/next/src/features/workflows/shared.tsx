'use client'

import { useState, type ReactNode } from 'react'
import { z } from 'zod'
import { errorText, ApiError } from '@/lib/api/client'
import { QueryState, Pagination } from '@/components/QueryState'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { useTranslation } from 'react-i18next'
import { useWorkflow, useWorkflowAction } from './api'

export function Feedback({ action }: { action: ReturnType<typeof useWorkflowAction> }) {
  const { t } = useTranslation()
  return (
    <>
      {action.error && (
        <div role="alert">
          <p>{t(errorText(action.error))}</p>
          {action.error instanceof ApiError &&
            Object.entries(action.error.fields).map(([field, messages]) => (
              <p key={field}>
                {field}: {messages.map((m) => t(m)).join(' · ')}
              </p>
            ))}
        </div>
      )}
      {action.isSuccess && <p role="status">{t('Updated successfully.')}</p>}
    </>
  )
}
type Field = {
  name: string
  label: string
  type?:
    'text' | 'email' | 'password' | 'number' | 'date' | 'datetime-local' | 'textarea' | 'checkbox'
  value?: string | number | boolean | null
  options?: { value: string; label: string }[]
  required?: boolean
  min?: number
  max?: number
  readonly?: boolean
}
export function ActionForm({
  fields,
  submit,
  label,
  busy,
}: {
  fields: Field[]
  submit: (values: Record<string, unknown>) => void
  label: string
  busy?: boolean
}) {
  const { t } = useTranslation()
  return (
    <form
      className="grid gap-3 sm:grid-cols-2"
      onSubmit={(e) => {
        e.preventDefault()
        const fd = new FormData(e.currentTarget)
        const result: Record<string, unknown> = {}
        for (const f of fields) {
          const raw = fd.get(f.name)
          result[f.name] =
            f.type === 'checkbox'
              ? fd.has(f.name)
              : f.type === 'number'
                ? raw === '' || raw === null
                  ? null
                  : Number(raw)
                : raw === '' || raw === null
                  ? null
                  : String(raw)
          if (f.readonly) result[f.name] = f.value
        }
        submit(result)
      }}
    >
      {fields.map((f) => (
        <label key={f.name} className="block">
          {t(f.label)}
          {f.options ? (
            <select
              className="block border rounded p-2 w-full"
              name={f.name}
              defaultValue={String(f.value ?? '')}
              required={f.required}
              disabled={f.readonly}
            >
              {!f.required && <option value="">{t('None')}</option>}
              {f.options.map((o) => (
                <option key={o.value} value={o.value}>
                  {t(o.label)}
                </option>
              ))}
            </select>
          ) : f.type === 'checkbox' ? (
            <input
              className="ml-2"
              type="checkbox"
              name={f.name}
              defaultChecked={Boolean(f.value)}
            />
          ) : f.type === 'textarea' ? (
            <textarea
              className="block w-full border rounded p-2"
              name={f.name}
              defaultValue={String(f.value ?? '')}
              required={f.required}
              maxLength={f.max}
              rows={4}
            />
          ) : (
            <Input
              name={f.name}
              type={f.type ?? 'text'}
              defaultValue={String(f.value ?? '')}
              required={f.required}
              min={f.min}
              max={f.type === 'number' ? f.max : undefined}
              maxLength={f.type === 'text' ? f.max : undefined}
              readOnly={f.readonly}
            />
          )}
        </label>
      ))}
      <div className="sm:col-span-2">
        <Button disabled={busy}>{t(label)}</Button>
      </div>
    </form>
  )
}
export function Panel({ title, children }: { title: string; children: ReactNode }) {
  const { t } = useTranslation()
  return (
    <section className="border rounded-lg p-4 space-y-4 bg-card">
      <h2 className="text-lg font-semibold">{t(title)}</h2>
      {children}
    </section>
  )
}
export function Paged<T extends { id: string | number }>({
  path,
  schema,
  render,
}: {
  path: string
  schema: z.ZodType<{ data: T[]; meta: { last_page: number } }>
  render: (row: T) => ReactNode
}) {
  const [page, setPage] = useState(1)
  const q = useWorkflow(path, schema, page)
  return (
    <>
      <QueryState pending={q.isLoading} error={q.error} retry={() => void q.refetch()} />
      {q.data?.data.map((row) => (
        <div className="border-b pb-3 space-y-2" key={row.id}>
          {render(row)}
        </div>
      ))}
      {q.data && <Pagination page={page} last={q.data.meta.last_page} onPage={setPage} />}
    </>
  )
}
