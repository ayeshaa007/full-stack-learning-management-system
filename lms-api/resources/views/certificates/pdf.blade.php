<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Certificate of Completion - {{ $certificate->certificate_number }}</title>
    <style>
        @page {
            margin: 0;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: Helvetica, Arial, sans-serif;
            color: #1F3A5F;
            background: #FFFFFF;
        }

        .certificate {
            width: 297mm;
            height: 210mm;
            padding: 12mm;
            background: #FFFFFF;
        }

        .frame {
            width: 100%;
            height: 100%;
            border: 3px solid #1F3A5F;
            padding: 5mm;
        }

        .inner-frame {
            width: 100%;
            height: 100%;
            border: 1px solid #D9A441;
            padding: 12mm 16mm;
            text-align: center;
            position: relative;
        }

        .brand {
            font-size: 12px;
            letter-spacing: 4px;
            text-transform: uppercase;
            color: #5B6472;
            margin-bottom: 8mm;
        }

        h1 {
            margin: 0 0 4mm 0;
            font-size: 35px;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: #1F3A5F;
            font-weight: bold;
        }

        .subtitle {
            margin: 0 0 8mm 0;
            font-size: 14px;
            color: #5B6472;
        }

        .presented-to {
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 2px;
            color: #5B6472;
            margin-bottom: 3mm;
        }

        .student-name {
            font-size: 34px;
            font-weight: bold;
            color: #1F3A5F;
            margin: 0 0 6mm 0;
            border-bottom: 1px solid #DCE6F0;
            padding-bottom: 4mm;
        }

        .completion-text {
            font-size: 13px;
            color: #5B6472;
            margin: 0 0 3mm 0;
        }

        .course-title {
            font-size: 24px;
            font-weight: bold;
            color: #B8861E;
            margin: 0 0 8mm 0;
        }

        .details {
            width: 100%;
            margin-top: 2mm;
            border-collapse: collapse;
            font-size: 12px;
        }

        .details td {
            padding: 3mm 5mm;
            border-top: 1px solid #DCE6F0;
            text-align: left;
            vertical-align: top;
        }

        .details .label {
            width: 24%;
            color: #5B6472;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-size: 10px;
        }

        .details .value {
            color: #1F3A5F;
            font-weight: bold;
        }

        .seal {
            position: absolute;
            right: 6mm;
            bottom: 18mm;
            width: 26mm;
            height: 26mm;
            border: 2px solid #D9A441;
            border-radius: 50%;
            text-align: center;
            color: #B8861E;
            font-size: 8px;
            line-height: 1.25;
            padding-top: 6mm;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .verification {
            margin-top: 6mm;
            font-size: 9px;
            color: #5B6472;
            line-height: 1.45;
            word-break: break-all;
        }

        .verification strong {
            color: #1F3A5F;
        }
    </style>
</head>
<body>
    <div class="certificate">
        <div class="frame">
            <div class="inner-frame">
                <p class="brand">Eduvia Learning Management System</p>
                <h1>Certificate of Completion</h1>
                <p class="subtitle">This certificate is proudly presented to</p>

                <p class="presented-to">Student</p>
                <p class="student-name">{{ $certificate->student_name }}</p>

                <p class="completion-text">for successfully completing all required lessons of</p>
                <p class="course-title">{{ $certificate->course_title }}</p>

                <table class="details">
                    <tr>
                        <td class="label">Instructor</td>
                        <td class="value">{{ $certificate->instructor_name }}</td>
                        <td class="label">Completion Date</td>
                        <td class="value">{{ $certificate->completed_at->format('F j, Y') }}</td>
                    </tr>
                    <tr>
                        <td class="label">Certificate ID</td>
                        <td class="value">{{ $certificate->certificate_number }}</td>
                        <td class="label">Issued On</td>
                        <td class="value">{{ $certificate->issued_at->format('F j, Y') }}</td>
                    </tr>
                </table>

                <div class="seal">
                    Verified<br>
                    Eduvia LMS
                </div>

                <div class="verification">
                    <strong>Certificate ID:</strong> {{ $certificate->certificate_number }}<br>
                    <strong>Verification code:</strong> {{ $certificate->verification_code }}<br>
                    <strong>Verify online:</strong> {{ url('/api/v1/certificates/verify/'.$certificate->verification_code) }}
                </div>
            </div>
        </div>
    </div>
</body>
</html>
