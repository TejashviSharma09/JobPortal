import { z } from 'zod'
import { envelope, paginated } from './schema'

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
    published_at: z.iso.datetime({ offset: true }).nullable().optional(),
    expires_at: z.iso.datetime({ offset: true }).nullable().optional(),
})
export const jobsSchema = paginated(jobSchema)
export const jobDetailSchema = envelope(
    jobSchema.extend({ description: text, skills: z.array(z.object({ id, name: z.string() })) }),
)
export type ApiJob = z.infer<typeof jobSchema>
export const sessionSchema = envelope(
    z.object({
        id,
        name: z.string(),
        email: z.string(),
        roles: z.array(z.enum(['candidate', 'recruiter', 'admin'])),
    }),
)
export const profileSchema = envelope(
    z.object({
        headline: text,
        experience_months: z.number().nullable(),
        visibility: z.enum(['private', 'recruiters']),
    }),
)
export const resumesSchema = envelope(z.array(z.object({ id, name: z.string(), size: z.number() })))
export const savedSchema = paginated(z.object({ id, title: z.string() }))
export const applicationsSchema = paginated(
    z.object({ id, title: text, status: z.string(), can_withdraw: z.boolean(), created_at: text }),
)
export const interviewsSchema = paginated(
    z.object({ id, starts_at: text, ends_at: text, timezone: z.string(), status: z.string() }),
)
export const notificationsSchema = paginated(
    z.object({ id: z.string(), type: z.string(), read_at: text, created_at: text }),
)
export const companiesSchema = paginated(z.object({ id, name: z.string() }))
export const recruiterJobsSchema = paginated(
    z.object({
        id,
        title: z.string(),
        status: z.string(),
        archived: z.boolean(),
        applications: z.number(),
        can_submit: z.boolean(),
        can_close: z.boolean(),
    }),
)
export const recruiterApplicationsSchema = paginated(
    z.object({
        id,
        title: text,
        job_id: id,
        candidate: text,
        status: z.string(),
        transitions: z.array(z.string()),
    }),
)
export const countsSchema = envelope(
    z.object({
        jobs: z.number(),
        applications: z.number(),
        statuses: z.record(z.string(), z.number()),
    }),
)
export const adminSchema = envelope(z.record(z.string(), z.number()))
export const paymentSchema = paginated(
    z.object({
        id: z.string(),
        gateway: z.string(),
        status: z.string(),
        currency: z.string(),
        paid_at: text,
    }),
)
export const companySchema = envelope(z.object({ id, name: z.string(), description: text }))
