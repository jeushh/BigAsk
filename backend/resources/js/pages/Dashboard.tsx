import { Head, Link, useForm } from "@inertiajs/react";
import { useEffect, useRef, useState } from "react";
import {
    Sprout,
    LayoutDashboard,
    Package,
    ArrowDownToLine,
    ReceiptText,
    LogOut,
    Info,
    ArrowUpRight,
} from "lucide-react";
import { Button } from "../components/ui/button";
type Product = {
    id: number;
    name: string;
    sack_grams: number;
    price_centavos: number;
    physical_grams: number;
    reserved_grams: number;
    available_grams: number;
};
type Props = {
    business: { id: number; name: string; is_demo: boolean; timezone: string };
    products: { data: Product[]; current_page: number; last_page: number };
    suppliers: { id: number; name: string }[];
    movements: {
        id: number;
        kind: string;
        grams: number;
        total_centavos?: number;
        created_at: string;
    }[];
    notice?: string;
};
export const php = (n: number | null | undefined) =>
    typeof n !== "number" || !Number.isFinite(n) ? "—" :
    new Intl.NumberFormat("en-PH", {
        style: "currency",
        currency: "PHP",
    }).format(n / 100);
const kg = (n: number) =>
    new Intl.NumberFormat("en-PH", { maximumFractionDigits: 3 }).format(
        n / 1000,
    );
export function EntryForm({
    mode,
    business,
    products,
    suppliers,
}: {
    mode: "receipt" | "sale";
    business: number;
    products: Pick<Product, "id" | "name" | "sack_grams" | "price_centavos">[];
    suppliers: Props["suppliers"];
}) {
    const [weight, setWeight] = useState("25");
    const [cost, setCost] = useState("1000.00");
    const form = useForm({
        product_id: String(products[0]?.id ?? ""),
        supplier_id: String(suppliers[0]?.id ?? ""),
        grams: 25000,
        total_centavos: 100000,
        sacks: 1,
        idempotency_key: crypto.randomUUID(),
    });
    const lastSubmission = useRef<{
        key: string;
        mode: "receipt" | "sale";
        signature: string;
    } | null>(null);
    const error = Object.entries(form.errors)
        .filter(([field]) =>
            mode === "receipt"
                ? field !== "sacks"
                : !["supplier_id", "grams", "total_centavos"].includes(
                      field,
                  ),
        )
        .map(([, message]) => message)
        .join(" ");
    useEffect(() => {
        if (
            products.length &&
            !products.some((product) => String(product.id) === form.data.product_id)
        ) {
            form.setData("product_id", String(products[0].id));
            form.clearErrors("product_id");
        }
    }, [form.data.product_id, products]);
    const selected = products.find(
        (p) => String(p.id) === form.data.product_id,
    );
    return (
        <form
            className="entry-form"
            onSubmit={(e) => {
                e.preventDefault();
                const payload =
                    mode === "receipt"
                        ? {
                              product_id: form.data.product_id,
                              supplier_id: form.data.supplier_id,
                              grams: form.data.grams,
                              total_centavos: form.data.total_centavos,
                          }
                        : {
                              product_id: form.data.product_id,
                              sacks: form.data.sacks,
                          };
                const signature = JSON.stringify(payload);
                let key = form.data.idempotency_key;
                const previous = lastSubmission.current;
                if (
                    previous?.key === key &&
                    (previous.mode !== mode || previous.signature !== signature)
                ) {
                    key = crypto.randomUUID();
                    form.setData("idempotency_key", key);
                }
                lastSubmission.current = { key, mode, signature };
                form.post(
                    "/businesses/" +
                        business +
                        (mode === "receipt" ? "/receipts" : "/sales"),
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            lastSubmission.current = null;
                            form.setData(
                                "idempotency_key",
                                crypto.randomUUID(),
                            );
                        },
                    },
                );
            }}
        >
            <h3>
                {mode === "receipt" ? "Receive rice" : "Record counter sale"}
            </h3>
            <p className="muted small">
                {mode === "receipt"
                    ? "Record goods already received from your supplier."
                    : "The server checks availability and calculates the price."}
            </p>
            <label htmlFor={mode + "product"}>Rice variety</label>
            <select
                id={mode + "product"}
                value={form.data.product_id}
                onChange={(e) => {
                    form.setData("product_id", e.target.value);
                    form.clearErrors("product_id");
                }}
            >
                {products.map((p) => (
                    <option key={p.id} value={p.id}>
                        {p.name} · {kg(p.sack_grams)} kg
                    </option>
                ))}
            </select>
            {mode === "receipt" ? (
                <>
                    <label htmlFor="supplier">Supplier</label>
                    <select
                        id="supplier"
                        value={form.data.supplier_id}
                        onChange={(e) => {
                            form.setData("supplier_id", e.target.value);
                            form.clearErrors("supplier_id");
                        }}
                    >
                        {suppliers.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </select>
                    <div className="form-row">
                        <div>
                            <label htmlFor="weight">Received weight (kg)</label>
                            <input
                                id="weight"
                                type="text"
                                inputMode="decimal"
                                pattern="[0-9]+([.][0-9]{1,3})?"
                                value={weight}
                                required
                                onChange={(e) => {
                                    setWeight(e.target.value);
                                    const [whole = "", fraction = ""] =
                                        e.target.value.split(".");
                                    form.setData(
                                        "grams",
                                        Number(whole) * 1000 +
                                            Number(fraction.padEnd(3, "0")),
                                    );
                                    form.clearErrors("grams");
                                }}
                            />
                        </div>
                        <div>
                            <label htmlFor="cost">Total cost (₱)</label>
                            <input
                                id="cost"
                                type="text"
                                inputMode="decimal"
                                pattern="[0-9]+([.][0-9]{1,2})?"
                                value={cost}
                                required
                                onChange={(e) => {
                                    setCost(e.target.value);
                                    const [whole = "", fraction = ""] =
                                        e.target.value.split(".");
                                    form.setData(
                                        "total_centavos",
                                        Number(whole) * 100 +
                                            Number(fraction.padEnd(2, "0")),
                                    );
                                    form.clearErrors("total_centavos");
                                }}
                            />
                        </div>
                    </div>
                </>
            ) : (
                <>
                    <label htmlFor="sacks">Number of sacks</label>
                    <input
                        id="sacks"
                        type="number"
                        min="1"
                        max="10000"
                        step="1"
                        required
                        value={form.data.sacks}
                        onChange={(e) => {
                            form.setData("sacks", Number(e.target.value));
                            form.clearErrors("sacks");
                        }}
                    />
                    <p className="sale-total">
                        Estimated total{" "}
                        <strong>
                            {php(
                                (selected?.price_centavos ?? 0) *
                                    form.data.sacks,
                            )}
                        </strong>
                    </p>
                </>
            )}
            {error && (
                <p role="alert" className="error">
                    {error}
                </p>
            )}
            <Button
                disabled={
                    form.processing ||
                    !products.length ||
                    (mode === "receipt" && !suppliers.length)
                }
                className="mt-4 w-full"
            >
                {form.processing
                    ? "Saving…"
                    : mode === "receipt"
                      ? "Save received stock"
                      : "Complete counter sale"}
            </Button>
        </form>
    );
}
export default function Dashboard({
    business,
    products,
    suppliers,
    movements,
    notice,
}: Props) {
    const [mode, setMode] = useState<"receipt" | "sale">("receipt");
    const physical = products.data.reduce(
            (a, p) => a + Number(p.physical_grams),
            0,
        ),
        reserved = products.data.reduce(
            (a, p) => a + Number(p.reserved_grams),
            0,
        );
    return (
        <div className="shell">
            <Head title="RiceFlow · Overview" />
            <aside className="sidebar">
                <div className="brand">
                    <Sprout />
                    RiceFlow
                </div>
                <p className="nav-label">Workspace</p>
                <a href="#overview" className="nav-item active">
                    <LayoutDashboard size={18} />
                    Overview
                </a>
                <a href="#inventory" className="nav-item">
                    <Package size={18} />
                    Inventory
                </a>
                <a href="#activity" className="nav-item">
                    <ReceiptText size={18} />
                    Stock activity
                </a>
                <div className="sidebar-footer">
                    <small>Rice trading, made clear.</small>
                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        className="nav-item"
                    >
                        <LogOut size={18} />
                        Sign out
                    </Link>
                </div>
            </aside>
            <div className="workspace">
                <header className="topbar">
                    <span>
                        <span className="status-dot" /> {business.name}
                    </span>
                    {business.is_demo && (
                        <span className="badge">Fictional demo data</span>
                    )}
                    <Link
                        href="/logout"
                        method="post"
                        as="button"
                        className="mobile-signout"
                    >
                        <LogOut size={16} /> Sign out
                    </Link>
                </header>
                <main id="overview" className="dashboard">
                    <div className="page-heading">
                        <div>
                            <p className="eyebrow">Your store at a glance</p>
                            <h1>Overview</h1>
                            <p className="muted">
                                Know what’s in stock. Keep every movement
                                accounted for.
                            </p>
                        </div>
                        <span className="small muted">{business.timezone}</span>
                    </div>
                    {notice && (
                        <div role="status" className="notice">
                            {notice}
                        </div>
                    )}
                    <div className="stats">
                        <article>
                            <span>Physical stock · this page</span>
                            <strong>
                                {kg(physical)} <small>kg</small>
                            </strong>
                            <p>Received and still on hand</p>
                        </article>
                        <article>
                            <span>Reserved · this page</span>
                            <strong>
                                {kg(reserved)} <small>kg</small>
                            </strong>
                            <p>Committed to confirmed pickups</p>
                        </article>
                        <article>
                            <span>Available · this page</span>
                            <strong>
                                {kg(physical - reserved)} <small>kg</small>
                            </strong>
                            <p>Ready for your next sale</p>
                        </article>
                    </div>
                    <div className="content-grid">
                        <section id="inventory" className="panel">
                            <div className="panel-heading">
                                <div>
                                    <h2>Rice inventory</h2>
                                    <p className="muted small">
                                        Live balances shared with the mobile
                                        catalog
                                    </p>
                                </div>
                                <Package size={20} />
                            </div>
                            <div className="table-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Variety</th>
                                            <th>Price / sack</th>
                                            <th>Physical</th>
                                            <th>Reserved</th>
                                            <th>Available</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {products.data.map((p) => (
                                            <tr key={p.id}>
                                                <td>
                                                    <strong>{p.name}</strong>
                                                    <small>
                                                        {kg(p.sack_grams)} kg
                                                        sack
                                                    </small>
                                                </td>
                                                <td>{php(p.price_centavos)}</td>
                                                <td>
                                                    {kg(p.physical_grams)} kg
                                                </td>
                                                <td>
                                                    {kg(p.reserved_grams)} kg
                                                </td>
                                                <td>
                                                    <span className="stock-value">
                                                        {kg(p.available_grams)}{" "}
                                                        kg
                                                    </span>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                                {!products.data.length && (
                                    <p className="empty">
                                        No rice products yet. Ask the owner to
                                        provision the catalog.
                                    </p>
                                )}
                            </div>
                            <div className="pagination">
                                <span>
                                    Page {products.current_page} of{" "}
                                    {products.last_page}
                                </span>
                                {products.current_page > 1 && (
                                    <Link
                                        href={
                                            "?page=" +
                                            (products.current_page - 1)
                                        }
                                    >
                                        Previous
                                    </Link>
                                )}
                                {products.current_page < products.last_page && (
                                    <Link
                                        href={
                                            "?page=" +
                                            (products.current_page + 1)
                                        }
                                    >
                                        Next
                                    </Link>
                                )}
                            </div>
                            <div className="dss-note">
                                <Info size={22} />
                                <div>
                                    <h3>Restocking needs a reliable history</h3>
                                    <p>
                                        Manual review required. Seven complete
                                        days of verified sales are needed before
                                        a baseline recommendation can be
                                        calculated.
                                    </p>
                                    <span className="badge">
                                        Owner review required
                                    </span>
                                </div>
                            </div>
                        </section>
                        <section className="panel">
                            <div className="form-tabs">
                                <Button
                                    variant={
                                        mode === "receipt"
                                            ? "default"
                                            : "outline"
                                    }
                                    onClick={() => setMode("receipt")}
                                >
                                    <ArrowDownToLine size={16} />
                                    Receiving
                                </Button>
                                <Button
                                    variant={
                                        mode === "sale" ? "default" : "outline"
                                    }
                                    onClick={() => setMode("sale")}
                                >
                                    <ArrowUpRight size={16} />
                                    Counter sale
                                </Button>
                            </div>
                            <EntryForm
                                mode={mode}
                                business={business.id}
                                products={products.data}
                                suppliers={suppliers}
                            />
                        </section>
                    </div>
                    <section id="activity" className="panel activity">
                        <div className="panel-heading">
                            <div>
                                <h2>Recent stock activity</h2>
                                <p className="muted small">
                                    The latest ten persisted receipts and
                                    counter sales
                                </p>
                            </div>
                            <ReceiptText size={20} />
                        </div>
                        <div className="table-scroll">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Record</th>
                                        <th>Weight</th>
                                        <th>Total</th>
                                        <th>Recorded</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {movements.map((m) => (
                                        <tr key={m.id}>
                                            <td>
                                                <strong>
                                                    {m.kind === "receipt"
                                                        ? "Goods received"
                                                        : "Counter sale"}{" "}
                                                    #{m.id}
                                                </strong>
                                            </td>
                                            <td>
                                                {Number(m.grams) > 0 ? "+" : ""}
                                                {kg(m.grams)} kg
                                            </td>
                                            <td>{php(m.total_centavos)}</td>
                                            <td>
                                                {new Date(
                                                    m.created_at.replace(
                                                        " ",
                                                        "T",
                                                    ) + "Z",
                                                ).toLocaleString("en-PH", {
                                                    timeZone: business.timezone,
                                                })}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {!movements.length && (
                                <p className="empty">
                                    No stock activity yet. Record your first
                                    delivery above.
                                </p>
                            )}
                        </div>
                    </section>
                    <footer className="muted small">
                        RiceFlow · Invitation-based pilot · All demo records are
                        fictional
                    </footer>
                </main>
            </div>
        </div>
    );
}
