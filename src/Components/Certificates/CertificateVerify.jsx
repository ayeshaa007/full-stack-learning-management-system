import React, { useCallback, useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import Navbar from '../Navbar/Navbar';
import { communityApi } from '../../services/communityApi';
import { getApiErrorMessage } from '../../utils/apiError';
import { formatDateTime } from '../../utils/money';
import './CertificateVerify.css';

const CertificateVerify = () => {
  const { verificationCode } = useParams();
  const [code, setCode] = useState(verificationCode ? String(verificationCode) : '');
  const [result, setResult] = useState(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [searched, setSearched] = useState(false);

  const verifyCode = useCallback(async (value) => {
    const trimmed = String(value || '').trim();

    if (!trimmed) {
      setResult(null);
      setError('Enter a certificate verification code.');
      setSearched(true);
      return;
    }

    setLoading(true);
    setError('');
    setResult(null);
    setSearched(true);

    try {
      const data = await communityApi.verifyCertificate(trimmed);
      setResult(data || null);
    } catch (err) {
      setError(getApiErrorMessage(err, 'Unable to verify this certificate.'));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    const paramCode = verificationCode ? String(verificationCode) : '';
    setCode(paramCode);

    if (paramCode.trim()) {
      verifyCode(paramCode);
    } else {
      setResult(null);
      setError('');
      setLoading(false);
      setSearched(false);
    }
  }, [verificationCode, verifyCode]);

  const handleSubmit = (event) => {
    event.preventDefault();
    verifyCode(code);
  };

  const completionDate = result
    ? (result.completionDate || (result.completedAt ? String(result.completedAt).slice(0, 10) : ''))
    : '';

  return (
    <>
      <Navbar />
      <div className="certificateVerify">
        <div className="certificateVerifyIntro">
          <h2>Verify a certificate</h2>
          <p>
            Enter the verification code from an Eduvia certificate to confirm that the record is
            valid. Only public certificate details are shown.
          </p>
        </div>

        <form className="certificateVerifyForm" onSubmit={handleSubmit}>
          <label htmlFor="certificate-verification-code">Certificate verification code</label>
          <div className="certificateVerifyRow">
            <input
              id="certificate-verification-code"
              type="text"
              value={code}
              onChange={(event) => setCode(event.target.value)}
              placeholder="Paste the verification code"
              autoComplete="off"
              spellCheck="false"
            />
            <button type="submit" disabled={loading}>
              {loading ? 'Verifying...' : 'Verify certificate'}
            </button>
          </div>
        </form>

        {loading ? <p className="certificateVerifyState">Verifying certificate...</p> : null}

        {!loading && error ? (
          <div className="certificateVerifyState" role="alert">
            <p className="certificateVerifyError">{error}</p>
          </div>
        ) : null}

        {!loading && !error && !result && !searched ? (
          <p className="certificateVerifyState">
            Certificate codes are included on issued certificates and available from the student
            dashboard.
          </p>
        ) : null}

        {!loading && !error && result ? (
          <div className="certificateVerifyCard" aria-live="polite">
            <span className="certificateVerifiedBadge">Verified</span>
            <h3>Certificate of completion</h3>
            <div className="certificateVerifyGrid">
              <p><strong>Student name</strong>{result.studentName}</p>
              <p><strong>Course title</strong>{result.courseTitle}</p>
              <p><strong>Instructor</strong>{result.instructorName}</p>
              <p><strong>Certificate ID</strong>{result.certificateNumber}</p>
              <p><strong>Completion date</strong>{completionDate || '—'}</p>
              <p><strong>Issued at</strong>{formatDateTime(result.issuedAt)}</p>
            </div>
          </div>
        ) : null}
      </div>
    </>
  );
};

export default CertificateVerify;
