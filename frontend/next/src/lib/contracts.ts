import { z } from 'zod'

// Mirrors the existing public Laravel v1 DTO consumed by React. Keep these
// three DTOs aligned until they are extracted into a shared package.
const id = z.number().int().positive().safe()
const text = z.string().nullable()
export const jobSchema = z.object({
  id,
  title: z.string(),
  company: z.object({ id, name: z.string() }).nullable(),
  location: z.object({ city: text, region: text, country_code: text, legacy_label: text }),
  category: z.object({ name: text }),
  work_arrangement: text,
  employment_type: text,
})
export const jobsSchema = z.object({
  data: z.array(jobSchema),
  meta: z.object({
    current_page: z.number().int().positive(),
    last_page: z.number().int().positive(),
    total: z.number().int().nonnegative(),
  }),
})
export const jobDetailSchema = z.object({
  data: jobSchema.extend({ description: text, skills: z.array(z.object({ id, name: z.string() })) }),
})
export const companySchema = z.object({
  data: z.object({ id, name: z.string(), description: text }),
})
export type PublicJob = z.infer<typeof jobSchema>
