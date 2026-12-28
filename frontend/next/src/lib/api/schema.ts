import { z } from 'zod'
export const envelope = <T extends z.ZodType>(schema: T) => z.object({ data: schema })
export const meta = z.object({
    current_page: z.number().int().positive(),
    last_page: z.number().int().positive(),
    total: z.number().int().nonnegative(),
})
export const paginated = <T extends z.ZodType>(item: T) => z.object({ data: z.array(item), meta })
