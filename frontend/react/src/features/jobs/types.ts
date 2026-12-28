// UI view model: map Laravel API resources into this shape in Task 4.
export type WorkArrangement = 'Remote' | 'Hybrid' | 'On-site'

export interface JobCardModel {
  id: number
  title: string
  company: string
  location: string
  arrangement: WorkArrangement
}

export type JobFilter = 'All' | WorkArrangement
