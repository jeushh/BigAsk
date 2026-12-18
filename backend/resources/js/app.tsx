import "../css/app.css";
import "@fontsource/ibm-plex-sans/400.css";
import "@fontsource/ibm-plex-sans/500.css";
import "@fontsource/ibm-plex-sans/600.css";
import "@fontsource/bricolage-grotesque/600.css";
import { createInertiaApp } from "@inertiajs/react";
import { createRoot } from "react-dom/client";
import Login from "./pages/Login";
import Dashboard from "./pages/Dashboard";
createInertiaApp({
    resolve: (name) => {
        if (name === "Login") return Login;
        if (name === "Dashboard") return Dashboard;
        throw new Error("Unknown page: " + name);
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
