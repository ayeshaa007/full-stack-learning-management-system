import React, { useContext, useEffect, useState } from 'react'
import { InstructorContext } from './InstructorContext';
import { AuthContext } from './AuthContext';

const InstructorProvider = ({ children }) => {
  const { user: authUser } = useContext(AuthContext);
  const [user, setUser] = useState({
    name: "",
    email: "",
    password: "",
  });

  const [instructors, setInstructors] = useState(() => {
    const saved = JSON.parse(localStorage.getItem("Instructors"));
    return Array.isArray(saved) ? saved : [];
  });

  // Authentication now comes only from the Laravel API. Legacy
  // CurrentInstructor localStorage sessions are intentionally ignored.
  const currentUser = authUser && authUser.role === "instructor"
    ? {
        id: authUser.id,
        name: authUser.name,
        email: authUser.email,
        role: authUser.role,
      }
    : null;

  const handleChange = (e) => {
    setUser({
      ...user,
      [e.target.name]: e.target.value,
    });
  };

  useEffect(() => {
    localStorage.setItem("Instructors", JSON.stringify(instructors));
  }, [instructors]);

  // For the admin dashboard - removes an instructor account by email.
  const removeInstructor = (email) => {
    setInstructors((prev) => prev.filter((item) => item.email !== email));
  };

  return (
    <InstructorContext.Provider
      value={{
        user,
        setUser,
        handleChange,
        currentUser,
        instructors,
        removeInstructor,
      }}
    >
      {children}
    </InstructorContext.Provider>
  );
};

export default InstructorProvider;
