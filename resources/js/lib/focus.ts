/** Lần tương tác gần nhất là chuột / chạm (true) hay bàn phím (false) */
let byPointer = false;

if (typeof window !== 'undefined') {
    window.addEventListener('pointerdown', () => (byPointer = true), true);
    window.addEventListener('keydown', () => (byPointer = false), true);
}

/**
 * Dùng cho onCloseAutoFocus của mọi menu, dropdown, hộp thoại.
 * Radix trả focus về nút mở khi đóng: đúng với bàn phím, nhưng đóng bằng chuột thì nút bị dính viền focus.
 */
export function returnFocusForKeyboard(event: Event): void {
    if (byPointer) {
        event.preventDefault();
    }
}
