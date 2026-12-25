import { Head, Link } from "@inertiajs/react";
import { EntryForm, php } from "./Dashboard";

type Props = {
    business: { id: number; name: string };
    products: { data: { id: number; name: string; sack_grams: number; price_centavos: number; available_grams: number }[]; current_page: number; last_page: number };
    notice?: string;
};

export default function Pos({ business, products, notice }: Props) {
    return (
        <main className="dashboard">
            <Head title="RiceFlow · Counter sale" />
            <header className="topbar">
                <strong>{business.name}</strong>
                <Link href="/logout" method="post" as="button">Sign out</Link>
            </header>
            <h1>Counter sale</h1>
            {notice && <p role="status" className="notice">{notice}</p>}
            <section className="panel">
                <table>
                    <thead><tr><th>Rice variety</th><th>Price / sack</th><th>Available (kg)</th></tr></thead>
                    <tbody>{products.data.map(p => <tr key={p.id}><td>{p.name}</td><td>{php(p.price_centavos)}</td><td>{p.available_grams / 1000}</td></tr>)}</tbody>
                </table>
                <nav className="pagination">
                    {products.current_page > 1 && <Link href={`?page=${products.current_page - 1}`}>Previous</Link>}
                    {products.current_page < products.last_page && <Link href={`?page=${products.current_page + 1}`}>Next</Link>}
                </nav>
                <EntryForm mode="sale" business={business.id} products={products.data} suppliers={[]} />
            </section>
        </main>
    );
}
