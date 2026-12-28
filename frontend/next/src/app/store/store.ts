import { configureStore, createSlice, type PayloadAction } from '@reduxjs/toolkit'

const selection = createSlice({
  name: 'recruitmentSelection',
  initialState: { companyId: null as number | null, selected: [] as number[] },
  reducers: {
    selectCompany(state, action: PayloadAction<number | null>) {
      state.companyId = action.payload
      state.selected = []
    },
    toggleApplication(state, action: PayloadAction<number>) {
      state.selected = state.selected.includes(action.payload)
        ? state.selected.filter((id) => id !== action.payload)
        : [...state.selected, action.payload]
    },
    clearSelection(state) {
      state.companyId = null
      state.selected = []
    },
  },
})
export const { selectCompany, toggleApplication, clearSelection } = selection.actions
export const createStore = () => configureStore({ reducer: { recruitment: selection.reducer } })
export type RootState = ReturnType<ReturnType<typeof createStore>['getState']>
export type AppDispatch = ReturnType<typeof createStore>['dispatch']
