
<?php
session_start();
require_once __DIR__ . '/config/database.php';
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Sign In | CareStash Health</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="assets/css/medical.css" rel="stylesheet">

    <script src="assets/js/medical-theme.js" defer></script>

    <style>

        /* =============================
           GENERAL STYLES
        ============================= */

        * {
            box-sizing: border-box;
        }

        body.carestash-login-page {
            margin: 0;
            padding: 35px 20px;

            min-height: 100vh;
            min-height: 100dvh;

            display: flex;
            justify-content: center;
            align-items: center;

            font-family: "Segoe UI", Arial, sans-serif;

            background:
                radial-gradient(
                    circle at 10% 10%,
                    #b9d5ff,
                    transparent 45%
                ),
                linear-gradient(
                    135deg,
                    #9bbcff,
                    #7999ed
                );

            color: #263b45;
        }

        /* =============================
           MAIN LOGIN CONTAINER
        ============================= */

        .login-container {
            display: grid;
            grid-template-columns: 1fr 1fr;

            width: 100%;
            max-width: 1080px;

            min-height: 620px;

            background: #ffffff;

            border-radius: 26px;
            overflow: hidden;

            box-shadow:
                0 25px 65px rgba(36, 67, 130, 0.22);

            animation: appear 0.6s ease;
        }

        /* =============================
           LEFT WELCOME PANEL
        ============================= */

        .welcome-panel {
            position: relative;
            isolation: isolate;
            overflow: hidden;

            min-height: 620px;

            background: linear-gradient(
                145deg,
                #cceee9,
                #9edbd4
            );
        }

        .welcome-panel::before {
            content: "";

            position: absolute;

            width: 700px;
            height: 530px;

            left: -190px;
            top: -260px;

            background: #ffffff;

            border-radius: 50%;

            z-index: -1;
        }

        .welcome-content {
            position: relative;
            z-index: 3;

            padding: 55px 42px;
        }

        .welcome-brand {
            font-size: 12px;
            font-weight: 750;

            letter-spacing: 3px;

            color: #24765f;

            margin-bottom: 40px;
        }

        .welcome-content h1 {
            font-size: 64px;
            font-weight: 850;

            letter-spacing: -3px;

            color: #263b3e;

            margin: 0 0 20px;
        }

        .welcome-content h1 span {
            color: #39ad93;
        }

        .welcome-content p {
            font-size: 17px;
            line-height: 1.8;

            color: #617777;

            margin: 0;
        }

        .welcome-footer {
            position: absolute;

            bottom: 25px;
            left: 35px;

            font-size: 12px;
            font-weight: 600;

            color: #286c63;

            z-index: 3;
        }

        /* =============================
           BACKGROUND DECORATIONS
        ============================= */

        .decoration {
            position: absolute;

            border-radius: 50%;

            pointer-events: none;
        }

        .circle-one {
            width: 110px;
            height: 110px;

            top: -40px;
            left: -30px;

            border: 17px solid
                rgba(61, 180, 155, 0.20);
        }

        .circle-two {
            width: 220px;
            height: 220px;

            bottom: -80px;
            left: -80px;

            background:
                rgba(55, 170, 148, 0.16);
        }

        .circle-three {
            width: 45px;
            height: 45px;

            top: 40px;
            right: 35px;

            border: 9px solid
                rgba(255, 255, 255, 0.55);
        }

        .circle-four {
            width: 24px;
            height: 24px;

            top: 100px;
            right: 85px;

            border: 6px solid
                rgba(255, 224, 151, 0.65);
        }

        /* =============================
           DOCTOR ILLUSTRATION
        ============================= */

        .doctor-illustration {
            position: absolute;

            right: -25px;
            bottom: 35px;

            width: 79%;
            max-height: 420px;

            z-index: 2;

            filter:
                drop-shadow(
                    0 15px 15px
                    rgba(30, 93, 90, 0.12)
                );
        }

        /* =============================
           RIGHT LOGIN PANEL
        ============================= */

        .login-panel {
            display: flex;
            align-items: center;
            justify-content: center;

            padding: 50px;

            background: #ffffff;
        }

        .login-content {
            width: 100%;
            max-width: 350px;
        }

        /* =============================
           CARESTASH LOGO
        ============================= */

        .login-brand {
            display: flex;
            align-items: center;
            justify-content: center;

            gap: 12px;

            margin-bottom: 40px;

            font-size: 25px;
        }

        .brand-icon {
            display: flex;
            align-items: center;
            justify-content: center;

            width: 45px;
            height: 45px;

            border-radius: 13px;

            background: linear-gradient(
                135deg,
                #42bfa2,
                #24765f
            );

            color: #ffffff;

            font-size: 35px;
            font-weight: 500;
            line-height: 1;

            box-shadow:
                0 6px 16px
                rgba(36, 118, 95, 0.18);
        }

        .login-brand strong {
            color: #24765f;
            font-weight: 750;
        }

        .login-brand span {
            color: #53696f;
            font-weight: 400;
        }

        /* =============================
           LOGIN HEADING
        ============================= */

        .login-heading {
            text-align: center;

            margin-bottom: 30px;
        }

        .login-heading h2 {
            font-size: 29px;
            font-weight: 750;

            color: #263b45;

            margin-bottom: 8px;
        }

        .login-heading p {
            color: #77868e;

            font-size: 14px;

            margin: 0;
        }

        /* =============================
           INPUT FIELDS
        ============================= */

        .input-group-custom {
            margin-bottom: 22px;
        }

        .input-group-custom label {
            display: block;

            font-size: 13px;
            font-weight: 650;

            color: #40545c;

            margin-bottom: 8px;
        }

        .input-group-custom input {
            width: 100%;
            height: 50px;

            padding: 0 15px;

            border: 1px solid #dce5e8;
            border-radius: 9px;

            background: #f7f9fa;

            color: #263b45;

            outline: none;

            font-size: 14px;

            transition: 0.2s ease;
        }

        .input-group-custom input::placeholder {
            color: #899aa1;
        }

        .input-group-custom input:focus {
            background: #ffffff;

            border-color: #52b99d;

            box-shadow:
                0 0 0 4px
                rgba(82, 185, 157, 0.14);
        }

        /* =============================
           PASSWORD VISIBILITY
        ============================= */

        .password-wrapper {
            position: relative;
        }

        .password-wrapper input {
            padding-right: 50px;
        }

        .password-toggle {
            position: absolute;

            top: 50%;
            right: 12px;

            transform: translateY(-50%);

            display: flex;
            align-items: center;
            justify-content: center;

            width: 30px;
            height: 30px;

            border: none;

            background: transparent;

            color: #80949b;

            cursor: pointer;
        }

        .password-toggle:hover {
            color: #24765f;
        }

        /* =============================
           FORGOT PASSWORD
        ============================= */

        .forgot-password {
            text-align: right;

            margin-top: -8px;
            margin-bottom: 25px;
        }

        .forgot-password a {
            color: #278c77;

            font-size: 12px;
            font-weight: 650;

            text-decoration: none;
        }

        /* =============================
           LOGIN BUTTON
        ============================= */

        .login-button {
            display: block;

            width: 100%;
            height: 50px;

            border: none;
            border-radius: 50px;

            background: linear-gradient(
                110deg,
                #379d91,
                #4279d6
            );

            color: #ffffff;

            font-size: 15px;
            font-weight: 650;

            box-shadow:
                0 8px 20px
                rgba(66, 121, 214, 0.25);

            cursor: pointer;

            transition: 0.2s ease;
        }

        .login-button:hover {
            transform: translateY(-2px);

            box-shadow:
                0 12px 25px
                rgba(66, 121, 214, 0.32);
        }

        .login-button:active {
            transform: translateY(0);
        }

        /* =============================
           REGISTER AND ADMIN LINKS
        ============================= */

        .register-link {
            text-align: center;

            margin-top: 25px;

            font-size: 13px;

            color: #71838b;
        }

        .register-link a {
            color: #278c77;

            font-weight: 700;

            text-decoration: none;
        }

        .login-divider {
            height: 1px;

            background: #e5edef;

            margin: 25px 0 20px;
        }

        .admin-link {
            text-align: center;
        }

        .admin-link a {
            display: inline-flex;
            align-items: center;

            gap: 6px;

            color: #667e89;

            font-size: 12px;
            font-weight: 600;

            text-decoration: none;
        }

        .admin-link a:hover,
        .register-link a:hover,
        .forgot-password a:hover {
            color: #195a49;
            text-decoration: underline;
        }

        /* =============================
           ACCESSIBILITY
        ============================= */

        .login-content button:focus-visible,
        .login-content a:focus-visible {
            outline: 3px solid #428cce;
            outline-offset: 4px;
        }

        /* =============================
           ANIMATION
        ============================= */

        @keyframes appear {

            from {
                opacity: 0;
                transform: translateY(15px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }

        }

        @media (prefers-reduced-motion: reduce) {

            .login-container {
                animation: none;
            }

            .login-button,
            .input-group-custom input {
                transition: none;
            }

        }

        /* =============================
           DARK MODE
        ============================= */

        [data-theme="dark"]
        body.carestash-login-page {
            background: linear-gradient(
                135deg,
                #172b40,
                #213c57
            );
        }

        [data-theme="dark"] .login-container,
        [data-theme="dark"] .login-panel {
            background: #192c37;
        }

        [data-theme="dark"] .login-heading h2,
        [data-theme="dark"] .input-group-custom label {
            color: #e4eef2;
        }

        [data-theme="dark"] .login-brand strong,
        [data-theme="dark"] .register-link a,
        [data-theme="dark"] .forgot-password a {
            color: #76d7be;
        }

        [data-theme="dark"] .login-brand span,
        [data-theme="dark"] .login-heading p,
        [data-theme="dark"] .register-link,
        [data-theme="dark"] .admin-link a {
            color: #b0c4ce;
        }

        [data-theme="dark"] .input-group-custom input {
            background: #243e4b;

            border-color: #385564;

            color: #ffffff;
        }

        [data-theme="dark"] .input-group-custom input:focus {
            border-color: #76d7be;
        }

        [data-theme="dark"] .login-divider {
            background: #385564;
        }

        /* =============================
           TABLET RESPONSIVENESS
        ============================= */

        @media (max-width: 900px) {

            .login-panel {
                padding: 40px 30px;
            }

            .welcome-content {
                padding: 45px 30px;
            }

            .welcome-content h1 {
                font-size: 54px;
            }

            .doctor-illustration {
                width: 88%;
            }

        }

        /* =============================
           MOBILE RESPONSIVENESS
        ============================= */

        @media (max-width: 700px) {

            body.carestash-login-page {
                padding: 20px 15px 70px;
            }

            .login-container {
                grid-template-columns: 1fr;

                max-width: 450px;

                border-radius: 22px;
            }

            .welcome-panel {
                min-height: 240px;
            }

            .welcome-content {
                padding: 28px 24px;
            }

            .welcome-brand {
                font-size: 10px;

                margin-bottom: 20px;
            }

            .welcome-content h1 {
                font-size: 42px;

                margin-bottom: 12px;
            }

            .welcome-content p {
                font-size: 13px;
            }

            .doctor-illustration {
                width: 44%;

                max-height: 215px;

                bottom: 0;
                right: 0;
            }

            .welcome-footer {
                display: none;
            }

            .login-panel {
                padding: 35px 25px;
            }

            .login-brand {
                margin-bottom: 25px;

                font-size: 22px;
            }

            .login-heading h2 {
                font-size: 25px;
            }

        }

    </style>

</head>

<body class="carestash-login-page">

    <main class="login-container">

        <!-- =============================
             LEFT WELCOME PANEL
        ============================== -->

        <section class="welcome-panel">

            <div class="decoration circle-one"></div>
            <div class="decoration circle-two"></div>
            <div class="decoration circle-three"></div>
            <div class="decoration circle-four"></div>

            <div class="welcome-content">

                <div class="welcome-brand">
                    CARESTASH HEALTH
                </div>

                <h1>
                    HELLO<span>!</span>
                </h1>

                <p>
                    Please enter your details<br>
                    to continue.
                </p>

            </div>

            <!-- DOCTOR VECTOR ILLUSTRATION -->

            <svg class="doctor-illustration"
                 xmlns="http://www.w3.org/2000/svg"
                 viewBox="0 0 400 500"
                 role="img"
                 aria-label="Friendly doctor illustration">

                <defs>

                    <linearGradient id="skin"
                                    x1="0" y1="0"
                                    x2="1" y2="1">

                        <stop offset="0%"
                              stop-color="#ffe0bd"/>

                        <stop offset="100%"
                              stop-color="#dfa77e"/>

                    </linearGradient>

                    <linearGradient id="coat"
                                    x1="0" y1="0"
                                    x2="1" y2="1">

                        <stop offset="0%"
                              stop-color="#ffffff"/>

                        <stop offset="100%"
                              stop-color="#cbdde6"/>

                    </linearGradient>

                </defs>

                <!-- Shadow -->

                <ellipse cx="205"
                         cy="480"
                         rx="128"
                         ry="13"
                         fill="#24765f"
                         opacity=".13"/>

                <!-- Blue uniform -->

                <path d="M119 270 Q85 300 88 475
                         H318 Q321 300 281 270Z"
                      fill="#326bc5"/>

                <!-- Neck -->

                <rect x="170"
                      y="205"
                      width="62"
                      height="75"
                      rx="18"
                      fill="url(#skin)"/>

                <!-- Head -->

                <ellipse cx="200"
                         cy="157"
                         rx="79"
                         ry="96"
                         fill="url(#skin)"/>

                <!-- Ears -->

                <ellipse cx="121"
                         cy="167"
                         rx="15"
                         ry="22"
                         fill="#ecc09e"/>

                <ellipse cx="280"
                         cy="167"
                         rx="15"
                         ry="22"
                         fill="#ecc09e"/>

                <!-- Hair -->

                <path d="M121 140
                         Q94 71 158 53
                         Q228 22 277 77
                         Q294 102 279 143
                         L260 111
                         Q216 118 183 79
                         Q159 119 121 140Z"
                      fill="#79543d"/>

                <!-- Eyes -->

                <ellipse cx="169"
                         cy="151"
                         rx="7"
                         ry="9"
                         fill="#30414c"/>

                <ellipse cx="231"
                         cy="151"
                         rx="7"
                         ry="9"
                         fill="#30414c"/>

                <!-- Nose -->

                <path d="M200 156
                         Q194 172 202 175"
                      fill="none"
                      stroke="#cc9470"
                      stroke-width="3"
                      stroke-linecap="round"/>

                <!-- Smile -->

                <path d="M181 188
                         Q201 208 221 188"
                      fill="#a65545"/>

                <!-- White coat -->

                <path d="M169 255
                         L116 267
                         Q70 289 66 475
                         H177 L190 305Z"
                      fill="url(#coat)"/>

                <path d="M231 255
                         L281 267
                         Q320 285 334 475
                         H222 L211 305Z"
                      fill="url(#coat)"/>

                <!-- Coat collar -->

                <path d="M169 255
                         L135 315
                         L176 339
                         L190 305Z"
                      fill="#ffffff"/>

                <path d="M231 255
                         L267 315
                         L224 339
                         L211 305Z"
                      fill="#ffffff"/>

                <!-- Stethoscope -->

                <path d="M155 269
                         C116 295 129 375 164 375
                         C200 375 205 296 245 270"
                      fill="none"
                      stroke="#39535d"
                      stroke-width="9"
                      stroke-linecap="round"/>

                <path d="M244 271
                         Q280 302 272 348"
                      stroke="#39535d"
                      stroke-width="8"
                      fill="none"/>

                <circle cx="272"
                        cy="355"
                        r="18"
                        fill="#39535d"/>

                <circle cx="272"
                        cy="355"
                        r="11"
                        fill="#b8cfd5"/>

                <!-- Arm -->

                <path d="M93 291
                         Q49 322 80 397
                         Q92 422 125 402
                         L251 335
                         L224 290
                         L126 340Z"
                      fill="url(#coat)"/>

                <!-- Pointing hand -->

                <path d="M224 290
                         L253 263
                         L267 237
                         Q278 225 283 238
                         L274 262
                         L318 242
                         Q334 239 335 252
                         L293 281
                         Q280 306 252 329Z"
                      fill="url(#skin)"/>

                <!-- Pocket -->

                <rect x="260"
                      y="401"
                      width="39"
                      height="35"
                      rx="3"
                      stroke="#a6c3cb"
                      stroke-width="2"
                      fill="#e5f0f4"/>

                <!-- Medical cross -->

                <path d="M280 410 V427
                         M271 418 H289"
                      stroke="#39a78f"
                      stroke-width="5"
                      stroke-linecap="round"/>

            </svg>

            <div class="welcome-footer">
                Your health, securely connected.
            </div>

        </section>

        <!-- =============================
             RIGHT LOGIN PANEL
        ============================== -->

        <section class="login-panel">

            <div class="login-content">

                <!-- LOGO -->

                <div class="login-brand">

                    <div>
                        <strong>CareStash</strong>
                        <span>Health</span>
                    </div>

                </div>

                <!-- HEADING -->

                <div class="login-heading">

                    <h2>Welcome back!</h2>

                    <p>
                        Sign in to access your account.
                    </p>

                </div>

                <!-- LOGIN FORM -->

                <form method="POST"
                      action="login.php">

                    <!-- EMAIL ADDRESS -->

                    <div class="input-group-custom">

                        <label for="email">
                            Email address
                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            placeholder="Enter your email address"
                            autocomplete="email"
                            required
                        >

                    </div>

                    <!-- PASSWORD -->

                    <div class="input-group-custom">

                        <label for="password">
                            Password
                        </label>

                        <div class="password-wrapper">

                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >

                            <button
                                type="button"
                                id="passwordToggle"
                                class="password-toggle"
                                aria-label="Show password"
                                aria-pressed="false"
                            >

                                <svg width="20"
                                     height="20"
                                     viewBox="0 0 24 24"
                                     fill="none"
                                     stroke="currentColor"
                                     stroke-width="1.6"
                                     stroke-linecap="round"
                                     stroke-linejoin="round"
                                     aria-hidden="true">

                                    <path d="M2 12
                                             s3.5-7 10-7
                                             10 7 10 7
                                             -3.5 7-10 7
                                             -10-7-10-7z"/>

                                    <circle cx="12"
                                            cy="12"
                                            r="3"/>

                                    <path id="eyeSlash"
                                          d="M3 3 L21 21"
                                          style="display:none"/>

                                </svg>

                            </button>

                        </div>

                    </div>

                    <!-- FORGOT PASSWORD -->

                    <div class="forgot-password">

                        <a href="forgot_password.php">
                            Forgot password?
                        </a>

                    </div>

                    <!-- SIGN IN BUTTON -->

                    <button
                        type="submit"
                        name="login"
                        value="1"
                        class="login-button"
                    >
                        Sign in
                    </button>

                </form>

                <!-- REGISTER ACCOUNT -->

                <div class="register-link">

                    Don't have an account?

                    <a href="register.php">
                        Sign up
                    </a>

                </div>

                <div class="login-divider"></div>

                <!-- ADMINISTRATOR LOGIN -->

                <div class="admin-link">

                    <a href="admin/login.php">

                        <svg width="16"
                             height="16"
                             viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.7"
                             aria-hidden="true">

                            <path d="M12 22
                                     s8-4 8-11
                                     V5 l-8-3
                                     -8 3 v6
                                     c0 7 8 11 8 11z"/>

                            <path d="m9 12 2 2 4-4"/>

                        </svg>

                        Administrator sign in

                    </a>

                </div>

            </div>

        </section>

    </main>

    <!-- =============================
         JAVASCRIPT
    ============================== -->

    <script>

        const passwordInput =
            document.getElementById('password');

        const passwordToggle =
            document.getElementById('passwordToggle');

        const eyeSlash =
            document.getElementById('eyeSlash');

        passwordToggle.addEventListener(
            'click',
            function () {

                const isHidden =
                    passwordInput.type === 'password';

                passwordInput.type =
                    isHidden ? 'text' : 'password';

                eyeSlash.style.display =
                    isHidden ? 'block' : 'none';

                passwordToggle.setAttribute(
                    'aria-label',
                    isHidden
                        ? 'Hide password'
                        : 'Show password'
                );

                passwordToggle.setAttribute(
                    'aria-pressed',
                    String(isHidden)
                );

            }
        );

    </script>

</body>

</html>
