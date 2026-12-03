import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";

const pages: Record<string, { title: string; sections: { heading: string; body: string }[] }> = {
  about: {
    title: "About TrovJet",
    sections: [
      { heading: "Our mission", body: "TrovJet helps customers order fresh Cambodian dishes, noodles and drinks fast — delivered to your door or ready for pick-up." },
      { heading: "What TrovJet means", body: "TrovJet (ត្រូវចិត្ត) means right to your taste — fast preparation, fresh ingredients, made for you." },
      { heading: "Local first", body: "We support English and Khmer, US dollars and riel, with flexible delivery, pick-up and counter ordering." },
    ],
  },
  help: {
    title: "Help centre",
    sections: [
      { heading: "Where is my order?", body: "Open Orders from the menu to see the latest status of each order. Status updates come directly from the restaurant." },
      { heading: "Can I cancel?", body: "You can cancel an order while it is still pending. Once the restaurant confirms, please contact the restaurant." },
      { heading: "Paying in riel", body: "Choose KHR under Language & currency in your account. Prices are converted using the platform's configured rate." },
      { heading: "Vouchers", body: "Enter a voucher code at checkout. Each voucher shows its minimum order and maximum discount." },
    ],
  },
  terms: {
    title: "Terms & conditions",
    sections: [
      { heading: "Draft terms", body: "These terms are a placeholder for development and are not legally binding. Final terms will be published before TrovJet launches." },
      { heading: "Orders", body: "Orders are accepted directly by TrovJet. Final prices and totals are confirmed by TrovJet's servers at checkout." },
    ],
  },
  privacy: {
    title: "Privacy policy",
    sections: [
      { heading: "Data storage", body: "Account details, saved addresses, and submitted orders are persisted securely on TrovJet's Laravel API and PostgreSQL database, while your in-progress shopping cart is kept in browser storage until checkout." },
      { heading: "Your data", body: "TrovJet will never sell your personal data. Passwords are always hashed on the server and never stored in plain text." },
    ],
  },
};

type Props = { params: Promise<{ page: string }> };

export function generateStaticParams() {
  return Object.keys(pages).map((page) => ({ page }));
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { page } = await params;
  const content = pages[page];
  return content ? { title: content.title, alternates: { canonical: `/info/${page}` } } : { title: "Not found" };
}

export default async function InfoPage({ params }: Props) {
  const { page } = await params;
  const content = pages[page];
  if (!content) notFound();
  return (
    <article className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
      <h1 className="font-display text-4xl font-extrabold">{content.title}</h1>
      <div className="mt-8 space-y-6">
        {content.sections.map((section) => (
          <section key={section.heading} className="rounded-2xl border border-border bg-card p-6">
            <h2 className="font-display text-lg font-bold">{section.heading}</h2>
            <p className="mt-2 leading-7 text-muted">{section.body}</p>
          </section>
        ))}
      </div>
      <Link href="/" className="mt-8 inline-block font-semibold text-primary hover:underline">
        ← Back to TrovJet
      </Link>
    </article>
  );
}
