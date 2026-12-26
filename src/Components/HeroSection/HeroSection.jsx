import React, { useContext } from 'react';
import './HeroSection.css';
import { Link } from 'react-router-dom';
import { AcademicContext } from '../../Context/AcademicContext';
import { CampusIllustration } from '../ui/Illustrations';
import { Reveal } from '../ui/Motion';
import {
  IconArrowRight,
  IconCalendar,
  IconCheck,
  IconShield,
  IconSparkles,
} from '../ui/Icons';

const HeroSection = () => {
  const { structure } = useContext(AcademicContext);
  const institution = structure?.institution;
  const session = structure?.currentSession;

  return (
    <section className="heroSection">
      <div className="heroSection__inner ui-container">
        <div className="heroSection__content">
          <Reveal>
            <span className="ui-eyebrow">
              {institution ? institution.name : 'University-grade learning'}
            </span>
          </Reveal>

          <Reveal delay={0.06}>
            <h1>
              A structured place to <em>learn</em>, teach, and earn recognition.
            </h1>
          </Reveal>

          <Reveal delay={0.12}>
            <p className="heroSection__lede">
              Eduvia brings faculties, programs, and courses into one calm academic
              workspace. Follow a guided path, learn from real instructors, and verify
              every certificate.
            </p>
          </Reveal>

          <Reveal delay={0.18}>
            <div className="heroSection__cta">
              <Link to="/courses" className="ui-btn ui-btn--primary ui-btn--lg">
                Explore courses <IconArrowRight />
              </Link>
              <Link to="/certificates/verify" className="ui-btn ui-btn--secondary ui-btn--lg">
                <IconShield /> Verify a certificate
              </Link>
            </div>
          </Reveal>

          <Reveal delay={0.24}>
            <ul className="heroSection__points">
              <li><IconCheck /> Faculty-aligned course catalog</li>
              <li><IconCheck /> Progress tracking and deadlines</li>
              <li><IconCheck /> Publicly verifiable certificates</li>
            </ul>
          </Reveal>
        </div>

        <Reveal className="heroSection__visual" delay={0.1} y={24}>
          <div className="heroSection__badge heroSection__badge--session">
            <span className="heroSection__badgeIcon"><IconCalendar /></span>
            <div>
              <small>Academic session</small>
              <strong>{session ? session.name : 'Always open enrollment'}</strong>
            </div>
          </div>

          <CampusIllustration className="heroSection__illustration" />

          <div className="heroSection__badge heroSection__badge--path">
            <span className="heroSection__badgeIcon heroSection__badgeIcon--clay"><IconSparkles /></span>
            <div>
              <small>Learning path</small>
              <strong>Guided from lesson to certificate</strong>
            </div>
          </div>
        </Reveal>
      </div>
    </section>
  );
};

export default HeroSection;
