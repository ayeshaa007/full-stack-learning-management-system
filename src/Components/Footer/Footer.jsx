import React from 'react';
import './Footer.css';
import { Link } from 'react-router-dom';
import { IconMail, IconMapPin } from '../ui/Icons';

const Footer = () => (
  <footer className="footer">
    <div className="footer__inner ui-container">
      <div className="footer__brand">
        <span className="footer__eyebrow">Eduvia</span>
        <h3>A calmer way to run academic learning.</h3>
        <p>
          Structured programs, real instructor-led courses, and verifiable achievements
          for students and universities.
        </p>
        <div className="footer__meta">
          <span><IconMail /> registry@eduvia.example</span>
          <span><IconMapPin /> University learning, anywhere</span>
        </div>
      </div>

      <div className="footer__columns">
        <div>
          <h4>Learn</h4>
          <ul>
            <li><Link to="/courses">Course catalog</Link></li>
            <li><Link to="/#academic">Academic structure</Link></li>
            <li><Link to="/certificates/verify">Verify a certificate</Link></li>
            <li><Link to="/QandA">Questions &amp; answers</Link></li>
          </ul>
        </div>
        <div>
          <h4>Platform</h4>
          <ul>
            <li><Link to="/about">About Eduvia</Link></li>
            <li><Link to="/signup">Create an account</Link></li>
            <li><Link to="/login">Sign in</Link></li>
            <li><Link to="/notifications">Notifications</Link></li>
          </ul>
        </div>
      </div>
    </div>

    <div className="footer__bottom">
      <div className="ui-container footer__bottomInner">
        <p>© {new Date().getFullYear()} Eduvia University Learning Platform</p>
        <p>Built for students, instructors, and academic administrators.</p>
      </div>
    </div>
  </footer>
);

export default Footer;
