import { useState } from 'react';
import { CheckCircle2, KeyRound, LockKeyhole } from 'lucide-react';
import { reinitialiserMotDePasse } from '../services/authApi';

export default function ResetPasswordPage({ token }) {
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [done, setDone] = useState(false);

  async function submit(event) {
    event.preventDefault();
    if (password !== confirm) return setError('Les deux mots de passe doivent correspondre.');
    setError(''); setLoading(true);
    try {
      await reinitialiserMotDePasse(token, password);
      setDone(true);
      // Supprime le jeton de l'URL afin qu'il ne reste pas dans l'historique visible.
      window.history.replaceState(null, '', '/');
    } catch (e) { setError(e.message); }
    finally { setLoading(false); }
  }
  return (
    <main className="reset-page">
      <section className="auth-dialog reset-card" aria-labelledby="reset-title">
        <div className="auth-symbol">{done ? <CheckCircle2 /> : <KeyRound />}</div>
        <span className="auth-kicker">AMJD TOURISME</span>
        <h1 id="reset-title">{done ? 'Mot de passe modifié' : 'Nouveau mot de passe'}</h1>
        {done ? (
          <><p className="auth-subtitle">Vous pouvez vous reconnecter avec votre nouveau mot de passe.</p><a className="button button-primary auth-submit reset-link" href="/">Retour à l'accueil</a></>
        ) : (
          <form className="auth-form" onSubmit={submit}>
            <p className="auth-subtitle">Ce lien peut être utilisé une seule fois et expire au bout de 30 minutes.</p>
            <label className="auth-field"><span><LockKeyhole size={16}/> Nouveau mot de passe</span><input type="password" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} minLength={12} maxLength={72} required /></label>
            <label className="auth-field"><span><LockKeyhole size={16}/> Confirmer le mot de passe</span><input type="password" autoComplete="new-password" value={confirm} onChange={(e) => setConfirm(e.target.value)} minLength={12} maxLength={72} required /></label>
            {error && <p className="auth-error" role="alert">{error}</p>}
            <button type="submit" disabled={loading} className="button button-primary auth-submit">{loading ? 'Modification…' : 'Enregistrer mon mot de passe'}</button>
          </form>
        )}
      </section>
    </main>
  );
}
