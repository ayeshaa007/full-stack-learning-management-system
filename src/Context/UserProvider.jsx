import React, { useContext, useState } from 'react'
import { UserContext } from './UserContext'
import { AuthContext } from './AuthContext';
import { StudentContext } from './StudentContext';
import { InstructorContext } from './InstructorContext';
import { AdminContext } from './AdminContext';

const ROLE_BY_CHOICE = {
  stud: "student",
  instr: "instructor",
  admin: "admin",
};

const DASHBOARD_BY_ROLE = {
  student: "/student",
  instructor: "/instructor",
  admin: "/admin",
};

const UserProvider = ({ children }) => {
  const { login, register, logout } = useContext(AuthContext);
  const {
    user: studentUser,
    setUser: setStudentUser,
  } = useContext(StudentContext);
  const {
    user: instructorUser,
    setUser: setInstructorUser,
  } = useContext(InstructorContext);
  const {
    user: adminUser,
    setUser: setAdminUser,
  } = useContext(AdminContext);

  const [choice, setChoice] = useState("stud");

  let activeUser;
  if (choice === "stud") activeUser = studentUser;
  else if (choice === "instr") activeUser = instructorUser;
  else activeUser = adminUser;

  const clearForms = () => {
    setStudentUser({ name: "", email: "", password: "" });
    setInstructorUser({ name: "", email: "", password: "" });
    setAdminUser({ email: "", password: "" });
  };

  const clickLogin = async () => {
    const role = ROLE_BY_CHOICE[choice] || "student";
    const email = (activeUser.email || "").trim();
    const password = activeUser.password || "";

    if (email === "" || password === "") {
      return { redirectTo: null, error: "Please fill all fields." };
    }

    try {
      const authUser = await login({ email, password });

      // Keep the existing role tabs honest: an account can only log in
      // through the tab matching its server-assigned role.
      if (authUser.role !== role) {
        await logout();
        return {
          redirectTo: null,
          error: `This account is not registered as ${role}.`,
        };
      }

      clearForms();
      return {
        redirectTo: DASHBOARD_BY_ROLE[authUser.role] || null,
        error: "",
      };
    } catch (error) {
      return {
        redirectTo: null,
        error: error && error.message ? error.message : "Unable to log in. Please try again.",
      };
    }
  };

  const clickSignup = async () => {
    if (choice === "admin") return { redirectTo: null, error: "" };

    const role = ROLE_BY_CHOICE[choice] || "student";
    const name = (activeUser.name || "").trim();
    const email = (activeUser.email || "").trim();
    const password = activeUser.password || "";

    if (name === "" || email === "" || password === "") {
      return { redirectTo: null, error: "Please fill all fields." };
    }

    try {
      const authUser = await register({ name, email, password, role });
      clearForms();
      return {
        redirectTo: DASHBOARD_BY_ROLE[authUser.role] || null,
        error: "",
      };
    } catch (error) {
      return {
        redirectTo: null,
        error: error && error.message ? error.message : "Unable to create your account. Please try again.",
      };
    }
  };

  return (
    <UserContext.Provider value={{ clickLogin, clickSignup, setChoice, choice }}>
      {children}
    </UserContext.Provider>
  )
}

export default UserProvider
