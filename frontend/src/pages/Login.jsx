import React, { useState } from "react";
import { useNavigate } from "react-router-dom";
import api from "../services/api";
import { normalizarUsuario, ROLES } from "../utils/auth";

import {
  ArrowRight, Check, Eye, EyeOff, LoaderCircle, Lock, ScanLine, ShieldCheck,
} from "lucide-react";
import "@fontsource-variable/inter";
import "./Login.css";

const inputStyle = "cg:w-full cg:h-11 cg:px-3.5 cg:rounded-lg cg:border cg:border-solid cg:border-slate-300 cg:bg-slate-50 cg:text-[13px] cg:placeholder:text-slate-400 cg:focus:border-blue-500 cg:focus:outline-none cg:focus:ring-2 cg:focus:ring-blue-100";

function RoomStatus({ name, count, total }) {
  const complete = count === total;
  return (
    <div className="cg:w-[206px] cg:rounded-xl cg:bg-white/7 cg:border cg:border-solid cg:border-white/15 cg:p-4 cg:backdrop-blur-md"
      style={{ "--accent": complete ? "#5bdbaf" : "#f5a512" }}>
      <div className="cg:flex cg:items-center cg:gap-2 cg:text-[9px] cg:tracking-wider cg:font-bold cg:text-blue-100/80 cg:uppercase">
        <span className="cg:size-[7px] cg:rounded-full cg:bg-(--accent) cg:shadow-[0_0_10px_var(--accent)]" />
        {name}
      </div>
      <div className="cg:mt-1.5 cg:text-2xl cg:font-extrabold cg:tracking-tight">{count} / {total}</div>
      <div className="cg:flex cg:items-center cg:justify-between cg:text-[10px] cg:text-blue-100/85">
        {complete ? "Ingreso completado" : "Ingreso en proceso"}
        <span className="cg:grid cg:place-items-center cg:size-[18px] cg:rounded-full cg:bg-emerald-300/15 cg:text-(--accent)">
          {complete ? <Check size={12} /> : <span className="cg:size-1.5 cg:rounded-full cg:bg-current" />}
        </span>
      </div>
      <div className="cg:mt-2.5 cg:h-[3px] cg:rounded-full cg:bg-white/15">
        <div className="cg:h-full cg:rounded-full cg:bg-(--accent)" style={{ width: `${100 * count / total}%` }} />
      </div>
    </div>
  );
}

function CampusIntro() {
  return (
    <section className="cg:hidden cg:lg:block">
      <div className="cg:flex cg:items-center cg:gap-3 cg:text-[10px] cg:tracking-[.15em] cg:font-bold cg:text-blue-300">
        <span className="cg:w-6 cg:h-px cg:bg-blue-400" /> CONTROL DE ACCESO ACADÉMICO
      </div>
      <h1 className="cg:my-6 cg:text-[clamp(2.65rem,4.15vw,4.15rem)] cg:leading-[1.04] cg:tracking-[-.065em] cg:font-bold">
        Cada estudiante.<br />En el aula correcta.<br />
        <span className="cg:text-[#8cbaff]">En el tiempo correcto.</span>
      </h1>
      <p className="cg:max-w-[590px] cg:text-[15px] cg:leading-[1.8] cg:text-slate-300 cg:mb-8">
        Control rápido y seguro para exámenes universitarios masivos. Verifica identidades,
        habilitaciones y registra ingresos en tiempo real.
      </p>
      <div className="cg:flex cg:items-center cg:gap-1.5 cg:text-[9px] cg:font-bold cg:tracking-widest cg:text-emerald-100">
        <span className="cg:size-1.5 cg:rounded-full cg:bg-emerald-400 cg:shadow-[0_0_10px_#10b981]" />
        EN VIVO <span className="cg:ml-2 cg:text-slate-400">ESTADO DE INGRESO</span>
      </div>
      <div className="cg:mt-3 cg:flex cg:gap-3">
        <RoomStatus name="Aula Magna A" count={412} total={412} />
        <RoomStatus name="Centro de Cómputo" count={184} total={200} />
      </div>
    </section>
  );
}


export default function Login() {
  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(false);
  const [showPassword, setShowPassword] = useState(false);
  const navigate = useNavigate();

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError("");
    setLoading(true);

    try {
      const response = await api.post("/login", { username, password });
      localStorage.setItem("token", response.data.token);
      const usuario = normalizarUsuario(response.data);

      if (!usuario?.rol) {
        localStorage.removeItem("token");
        setError("El servidor autenticó la cuenta, pero no devolvió un rol válido. Revisa el perfil del usuario.");
        return;
      }

      localStorage.setItem("usuario", JSON.stringify(usuario || {}));

      const rol = usuario?.rol;

      if (rol === ROLES.ESTUDIANTE) {
        navigate("/estudiante/dashboard", { replace: true });
      } else {
        navigate("/", { replace: true });
      }
    } catch (err) {
      setError(
        err.response?.data?.message ||
          err.response?.data?.errors?.username?.[0] ||
          "Error al iniciar sesión. Verifique sus credenciales.",
      );
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="campus-login cg:relative cg:isolate cg:flex cg:min-h-screen cg:min-h-dvh cg:flex-col cg:overflow-hidden cg:px-4 cg:py-6 cg:text-white cg:lg:px-[5.6%] cg:lg:pt-10">
      <div aria-hidden="true" className="cg:pointer-events-none cg:absolute cg:inset-0 cg:-z-10 cg:hidden cg:lg:block">
        <svg viewBox="0 0 470 560" fill="none" stroke="currentColor" className="cg:absolute cg:left-[38%] cg:top-[22%] cg:w-[29%] cg:opacity-[.045]">
          <path d="M1 559V235a234 234 0 0 1 468 0v324ZM56 559V269a179 179 0 0 1 358 0v290" />
        </svg>
        <ScanLine className="cg:absolute cg:left-[38%] cg:top-[43%] cg:size-10 cg:rounded-xl cg:p-2.5 cg:border cg:border-solid cg:border-white/30 cg:opacity-20" />
      </div>
      <header className="cg:flex cg:items-center cg:gap-3 cg:self-center cg:lg:self-start">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" className="cg:size-10 cg:rounded-xl cg:border cg:border-solid cg:border-white/15 cg:bg-white/10 cg:p-1.5 cg:text-blue-200">
          <path d="M1 21h22M3 21V11a9 9 0 0 1 18 0v10M8 21v-9a4 4 0 0 1 8 0v9M10 17h4M11 13h2" />
        </svg>
        <strong className="cg:text-lg cg:tracking-[-.05em]">Campus Gate</strong>
        <span className="cg:h-5 cg:w-px cg:bg-white/25" />
        <span className="cg:text-xs cg:font-medium cg:text-blue-200/80">by DeltaSoft</span>
      </header>
      <main className="cg:mx-auto cg:grid cg:w-full cg:max-w-[1296px] cg:flex-1 cg:items-center cg:justify-items-center cg:py-9 cg:lg:grid-cols-[1fr_420px] cg:lg:justify-items-start cg:lg:gap-10 cg:lg:pb-14">
        <CampusIntro />
        <section className="cg:w-full cg:max-w-[420px] cg:rounded-[18px] cg:bg-white cg:px-5 cg:py-7 cg:sm:px-[39px] cg:sm:pt-[37px] cg:text-[#11253c] cg:shadow-2xl">
          <div className="cg:flex cg:items-center cg:gap-2.5 cg:text-[9px] cg:font-bold cg:tracking-widest">
            <span className="cg:grid cg:size-9 cg:place-items-center cg:rounded-xl cg:border cg:border-solid cg:border-blue-100 cg:bg-blue-50 cg:text-blue-600">
              <ShieldCheck size={18} />
            </span>
            ACCESO SEGURO
            <span className="cg:ml-auto cg:flex cg:items-center cg:gap-1 cg:text-[8px] cg:text-slate-500 cg:tracking-wider">
              <span className="cg:size-[5px] cg:rounded-full cg:bg-emerald-500" /> CONEXIÓN CIFRADA
            </span>
          </div>
          <h2 className="cg:mt-4 cg:mb-2 cg:text-[29px] cg:tracking-[-.05em] cg:font-bold">Bienvenido</h2>
          <p className="cg:text-xs cg:leading-5 cg:text-slate-500 cg:mb-7">Inicia sesión para gestionar el control de este recinto.</p>
          <form onSubmit={handleSubmit} className="cg:grid cg:gap-[18px]">
            <div>
              <label htmlFor="username" className="cg:block cg:mb-2 cg:text-xs cg:font-semibold">Correo institucional o usuario</label>
              <input id="username" type="text" autoComplete="username" className={inputStyle}
                placeholder="nombre@universidad.edu" value={username}
                onChange={(e) => setUsername(e.target.value)} required autoFocus />
            </div>
            <div>
              <label htmlFor="password" className="cg:block cg:mb-2 cg:text-xs cg:font-semibold">Contraseña</label>
              <div className="cg:relative">
                <input id="password" type={showPassword ? "text" : "password"} autoComplete="current-password"
                  className={`${inputStyle} cg:pr-12`} placeholder="Ingresa tu contraseña"
                  value={password} onChange={(e) => setPassword(e.target.value)} required />
                <button type="button" aria-label={showPassword ? "Ocultar contraseña" : "Mostrar contraseña"}
                  className="cg:absolute cg:right-0 cg:top-0 cg:grid cg:size-11 cg:place-items-center cg:border-none cg:bg-transparent cg:text-slate-500 cg:hover:text-blue-700"
                  onClick={() => setShowPassword((visible) => !visible)}>
                  {showPassword ? <EyeOff size={18} /> : <Eye size={18} />}
                </button>
              </div>
            </div>
            {error && (
              <div role="alert" className="cg:rounded-lg cg:bg-red-50 cg:p-3 cg:text-sm cg:text-red-800 cg:wrap-anywhere">{error}</div>
            )}
            <button type="submit" disabled={loading} aria-busy={loading}
              className="cg:mt-0.5 cg:flex cg:h-[46px] cg:w-full cg:items-center cg:justify-center cg:gap-2 cg:rounded-lg cg:border-none cg:bg-[#0b2240] cg:text-xs cg:font-bold cg:text-white cg:shadow-md cg:transition-colors cg:hover:bg-[#123159] cg:disabled:opacity-70">
              {loading ? (
                <><LoaderCircle size={16} className="cg:animate-spin" /> Verificando...</>
              ) : (
                <>Iniciar sesión <ArrowRight size={16} /></>
              )}
            </button>
          </form>
          <div className="cg:mt-[22px] cg:flex cg:items-center cg:justify-center cg:gap-2 cg:text-[10px] cg:text-slate-500">
            <Lock size={13} className="cg:text-blue-400" /> Tu sesión está protegida y cifrada
          </div>
        </section>
      </main>
      <footer className="cg:hidden cg:lg:block cg:text-[10px] cg:text-slate-400">
        © 2026 DeltaSoft — Plataforma de Control y Verificación Académica
      </footer>
    </div>
  );
}
