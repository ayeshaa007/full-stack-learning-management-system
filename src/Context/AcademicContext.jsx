import { createContext } from 'react';

export const AcademicContext = createContext({
  structure: null,
  loading: true,
  error: '',
  reload: () => {},
});
