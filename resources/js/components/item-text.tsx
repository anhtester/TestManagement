import { Link } from '@inertiajs/react';
import { useLinkContext } from '@/hooks/use-link-context';
import { splitItems } from '@/lib/item-links';

/** Chữ thường có mã REQ, TC, ticket, lần chạy: mã thành link tới đúng mục. Không dùng bên trong một link khác. */
export default function ItemText({ text }: { text: string }) {
    const at = useLinkContext();

    return at
        ? splitItems(text, at).map(({ text: part, href }, i) =>
              href ? (
                  <Link key={i} className="text-link" href={href}>
                      {part}
                  </Link>
              ) : (
                  part
              ),
          )
        : text;
}
