import { create } from 'zustand'
export const useUi = create<{ compact: boolean; toggle: () => void }>((set) => ({
  compact: false,
  toggle: () => set((state) => ({ compact: !state.compact })),
}))
