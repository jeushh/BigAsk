import { Head, useForm } from "@inertiajs/react";
import { Sprout, ArrowRight, ShieldCheck } from "lucide-react";
import { Button } from "../components/ui/button";
export default function Login() {
    const form = useForm({ email: "", password: "" });
    return (
        <main className="login-layout">
            <Head title="RiceFlow · Sign in" />
            <section className="login-intro">
                <div className="brand">
                    <Sprout /> RiceFlow
                </div>
                <span className="badge">Invitation-based pilot</span>
                <h1>
                    A clearer view
                    <br />
                    of every sack.
                </h1>
                <p>
                    Stock, sales and informed restocking.
                    <br />
                    One place to keep your rice business moving.
                </p>
                <div className="intro-note">
                    <ShieldCheck />
                    <span>
                        Business-scoped access
                        <br />
                        <small>
                            Fictional businesses · thesis demonstration
                        </small>
                    </span>
                </div>
            </section>
            <section className="login-form">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post("/login");
                    }}
                >
                    <span className="eyebrow">Store management</span>
                    <h2>Welcome back</h2>
                    <p className="muted">
                        Sign in with your invited staff account.
                    </p>
                    <label htmlFor="email">Email address</label>
                    <input
                        id="email"
                        type="email"
                        autoComplete="username"
                        value={form.data.email}
                        onChange={(e) => {
                            form.setData("email", e.target.value);
                            form.clearErrors();
                        }}
                        required
                    />
                    <label htmlFor="password">Password</label>
                    <input
                        id="password"
                        type="password"
                        autoComplete="current-password"
                        value={form.data.password}
                        onChange={(e) => {
                            form.setData("password", e.target.value);
                            form.clearErrors();
                        }}
                        required
                    />
                    {Object.values(form.errors).map((error) => (
                        <p role="alert" className="error" key={error}>
                            {error}
                        </p>
                    ))}
                    <Button disabled={form.processing} className="w-full mt-6">
                        {form.processing ? "Signing in…" : "Sign in"}
                        <ArrowRight size={16} />
                    </Button>
                    <p className="small muted">
                        Need access? Contact your pilot administrator.
                    </p>
                </form>
            </section>
        </main>
    );
}
