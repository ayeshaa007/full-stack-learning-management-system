import React, { useContext, useEffect, useState } from 'react'
import { StudentContext } from './StudentContext';
import { AuthContext } from './AuthContext';

const StudentProvider = ({ children }) => {
  const { user: authUser } = useContext(AuthContext);
  const [user, setUser] = useState({
    name: "",
    email: "",
    password: "",
  });

  const [students, setStudents] = useState(() => {
    const saved = JSON.parse(localStorage.getItem("Students"));
    return Array.isArray(saved) ? saved : [];
  });

  // Authentication now comes only from the Laravel API. Legacy
  // CurrentStudent localStorage sessions are intentionally ignored.
  const currentUser = authUser && authUser.role === "student"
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
    localStorage.setItem("Students", JSON.stringify(students));
  }, [students]);

  // For the admin dashboard - removes a student account by email.
  const removeStudent = (email) => {
    setStudents((prev) => prev.filter((item) => item.email !== email));
  };

  return (
    <StudentContext.Provider
      value={{
        user,
        setUser,
        handleChange,
        currentUser,
        students,
        removeStudent,
      }}
    >
      {children}
    </StudentContext.Provider>
  );
};

export default StudentProvider;
