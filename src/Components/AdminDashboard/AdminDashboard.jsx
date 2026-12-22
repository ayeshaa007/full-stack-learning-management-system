import React, { useContext, useState } from 'react';
import './AdminDashboard.css';
import { AuthContext } from '../../Context/AuthContext';
import Navbar from '../Navbar/Navbar';
import AdminOverview from './AdminOverview';
import AdminUsers from './AdminUsers';
import AdminCourses from './AdminCourses';
import AdminCategories from './AdminCategories';
import AdminOrders from './AdminOrders';

const TABS = [
  { key: 'overview', label: 'Overview' },
  { key: 'users', label: 'Users' },
  { key: 'courses', label: 'Courses' },
  { key: 'categories', label: 'Categories' },
  { key: 'orders', label: 'Orders' },
];

const AdminDashboard = () => {
  const { token, user } = useContext(AuthContext);
  const [activeTab, setActiveTab] = useState('overview');

  return (
    <>
      <Navbar />
      <div className="adminDashboard">
        <aside className="left">
          <div className="adminIdentity">
            <span>Signed in as</span>
            <strong>{user?.name || 'Administrator'}</strong>
          </div>
          <ul>
            {TABS.map((tab) => (
              <li key={tab.key}>
                <button
                  type="button"
                  className={activeTab === tab.key ? 'adminTab activeBar' : 'adminTab'}
                  onClick={() => setActiveTab(tab.key)}
                >
                  {tab.label}
                </button>
              </li>
            ))}
          </ul>
        </aside>

        <main className="right">
          {activeTab === 'overview' ? <AdminOverview token={token} /> : null}
          {activeTab === 'users' ? <AdminUsers token={token} /> : null}
          {activeTab === 'courses' ? <AdminCourses token={token} /> : null}
          {activeTab === 'categories' ? <AdminCategories token={token} /> : null}
          {activeTab === 'orders' ? <AdminOrders token={token} /> : null}
        </main>
      </div>
    </>
  );
};

export default AdminDashboard;
