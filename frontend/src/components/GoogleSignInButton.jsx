import { useEffect, useRef, useState } from 'react';

const clientId = import.meta.env.VITE_GOOGLE_CLIENT_ID || '';

function loadGoogleIdentity() {
  if (window.google?.accounts?.id) return Promise.resolve();
  return new Promise((resolve, reject) => {
    let script = document.querySelector('#google-identity-services');
    if (!script) {
      script = document.createElement('script');
      script.id = 'google-identity-services';
      script.src = 'https://accounts.google.com/gsi/client';
      script.async = true;
      script.defer = true;
      document.head.appendChild(script);
    }
    if (window.google?.accounts?.id) return resolve();
    script.addEventListener('load', resolve, { once: true });
    script.addEventListener('error', () => reject(new Error('Impossible de charger Google Identity Services.')), { once: true });
  });
}

export default function GoogleSignInButton({ onCredential, disabled = false }) {
  const buttonRef = useRef(null);
  const callbackRef = useRef(onCredential);
  const [error, setError] = useState('');
  callbackRef.current = onCredential;

  useEffect(() => {
    if (!clientId) return undefined;
    let alive = true;
    loadGoogleIdentity().then(() => {
      if (!alive || !buttonRef.current) return;
      window.google.accounts.id.initialize({
        client_id: clientId,
        callback: (response) => {
          if (alive && response?.credential) callbackRef.current(response.credential);
        },
        ux_mode: 'popup',
      });
      buttonRef.current.replaceChildren();
      window.google.accounts.id.renderButton(buttonRef.current, {
        type: 'standard',
        theme: 'outline',
        size: 'large',
        text: 'continue_with',
        shape: 'pill',
        width: Math.min(360, Math.max(220, buttonRef.current.clientWidth)),
        locale: 'fr',
      });
    }).catch((e) => { if (alive) setError(e.message); });
    return () => { alive = false; };
  }, []);

  if (!clientId) return <p className="auth-hint">Connexion Google : configurez GOOGLE_CLIENT_ID dans le fichier .env du projet.</p>;
  return (
    <div className={`auth-google-container ${disabled ? 'auth-google-disabled' : ''}`}>
      <div ref={buttonRef} className="auth-google-button" aria-label="Continuer avec Google" />
      {error && <p className="auth-error" role="alert">{error}</p>}
    </div>
  );
}
