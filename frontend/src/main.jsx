import React from 'react'
import ReactDOM from 'react-dom/client'
import App from './App.jsx'
import 'bootstrap/dist/css/bootstrap.min.css'
import 'bootstrap/dist/js/bootstrap.bundle.min.js'
import 'bootstrap-icons/font/bootstrap-icons.css'
import './index.css'

if ('serviceWorker' in navigator && (import.meta.env.PROD || ['localhost', '127.0.0.1'].includes(window.location.hostname))) {
  window.addEventListener('load', () => navigator.serviceWorker.register('/service-worker.js'));
}

ReactDOM.createRoot(document.getElementById('root')).render(
  <React.StrictMode>
    <App />
  </React.StrictMode>,
)
