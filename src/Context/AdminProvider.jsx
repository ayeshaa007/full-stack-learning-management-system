import React, { useContext, useState } from 'react'
import { AdminContext } from './AdminContext';
import { AuthContext } from './AuthContext';

const AdminProvider = ({ children }) => {
  const { user: authUser } = useContext(AuthContext);
  const [user, setUser] = useState({
    email: "",
    password: "",
  });

  // Admin authentication comes only from the Laravel API. Legacy
  // CurrentAdmin/Admins localStorage entries are ignored and untouched.
  const currentUser = authUser && authUser.role === "admin"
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

  return (
    <AdminContext.Provider
      value={{
        user,
        setUser,
        handleChange,
        currentUser,
      }}
    >
      {children}
    </AdminContext.Provider>
  );
};

export default AdminProvider;
