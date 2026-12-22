export const getApiErrorMessage = (error, fallback = 'Something went wrong. Please try again.') => {
  if (error && error.errors && typeof error.errors === 'object') {
    const first = Object.values(error.errors)
      .flat()
      .find((value) => typeof value === 'string' && value.trim());

    if (first) return first;
  }

  if (error && typeof error.message === 'string' && error.message.trim()) {
    return error.message;
  }

  return fallback;
};
