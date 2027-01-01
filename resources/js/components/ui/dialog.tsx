import { router } from "@inertiajs/react"
import * as DialogPrimitive from "@radix-ui/react-dialog"
import { XIcon } from "lucide-react"
import * as React from "react"

import { Button } from "@/components/ui/button"
import { draftChanged, draftOf, onSaved, sentFrom } from "@/lib/draft"
import { returnFocusForKeyboard } from "@/lib/focus"
import { useT } from "@/lib/i18n"
import { cn } from "@/lib/utils"

function Dialog({
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Root>) {
  return <DialogPrimitive.Root data-slot="dialog" {...props} />
}

function DialogTrigger({
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Trigger>) {
  return <DialogPrimitive.Trigger data-slot="dialog-trigger" {...props} />
}

function DialogPortal({
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Portal>) {
  return <DialogPrimitive.Portal data-slot="dialog-portal" {...props} />
}

function DialogClose({
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Close>) {
  return <DialogPrimitive.Close data-slot="dialog-close" {...props} />
}

/* Nền tối không làm mờ (backdrop-blur), hộp đặt giữa bằng m-auto thay cho translate -50%: cuộn hộp thoại dài
   không bắt trình duyệt vẽ lại lớp mờ và chữ lệch nửa điểm ảnh (người dùng báo cuộn giật 22-12-2026). */
function DialogOverlay({
  className,
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Overlay>) {
  return (
    <DialogPrimitive.Overlay
      data-slot="dialog-overlay"
      className={cn(
        "data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 fixed inset-0 z-50 bg-[rgba(15,23,42,0.5)]",
        className
      )}
      {...props}
    />
  )
}

/**
 * Tầng của nền và hộp theo độ lồng nhau: nền luôn dưới hộp của nó, hộp con luôn trên hộp cha. Không dựa vào thứ tự gắn vào trang:
 * đóng rồi mở lại ngay khi hộp còn đang mờ dần thì thứ tự đảo, nền đè lên hộp và không bấm được gì (gặp 31-12-2026).
 * Từ 41 tới 50: trên thanh nổi (40), không quá menu, tooltip (50) và popover (60) mở từ trong hộp.
 */
const Depth = React.createContext(0)
const layer = (depth: number) => {
  const base = 41 + Math.min(depth, 4) * 2
  return { overlay: { zIndex: base }, content: { zIndex: base + 1 } }
}

const CONTENT =
  "bg-background data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 fixed inset-0 m-auto h-fit z-50 grid max-h-[calc(100svh-2rem)] w-full max-w-[calc(100%-2rem)] overflow-y-auto gap-4 rounded-[var(--radius-lg)] border border-[var(--border)] bg-[var(--surface)] p-6 shadow-[var(--shadow-lg)] duration-200 sm:max-w-lg"

/**
 * Đang nhập dở (người dùng yêu cầu 26-12-2026): bấm ra ngoài không đóng; Esc và nút X hỏi lại. Nút Huỷ thì đóng luôn vì đã
 * chủ ý. guard={false}: hộp chỉ để hỏi, không có gì để mất.
 */
function DialogContent({
  className,
  children,
  guard = true,
  style,
  onEscapeKeyDown,
  onInteractOutside,
  onPointerDownCapture,
  onKeyDownCapture,
  onInputCapture,
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Content> & { guard?: boolean }) {
  const t = useT()
  const depth = React.useContext(Depth)
  const own = layer(depth)
  const inner = layer(depth + 1)
  const box = React.useRef<HTMLDivElement>(null)
  const closer = React.useRef<HTMLButtonElement>(null)
  // giá trị các ô lúc mở, chốt lại ở lần chạm đầu tiên (danh sách có thể tải xong sau khi mở)
  const start = React.useRef<string[] | null>(null)
  const touched = React.useRef(false)
  const [asking, setAsking] = React.useState(false)

  // hộp thoại dựng sẵn từ đầu, nội dung chỉ có khi mở: mỗi lần mở là một mốc mới
  const mount = React.useCallback((node: HTMLDivElement | null) => {
    box.current = node
    touched.current = false
    start.current = node && draftOf(node)
  }, [])

  const touch = () => {
    if (!touched.current && box.current) {
      touched.current = true
      start.current = draftOf(box.current)
    }
  }
  // chưa chạm gì thì không thể có nội dung; trình soạn thảo tải xong sau khi mở làm các ô khác đi
  const dirty = () =>
    guard &&
    touched.current &&
    !!box.current &&
    !!start.current &&
    draftChanged(box.current, start.current)

  const hasDraft = React.useRef(dirty)
  React.useEffect(() => {
    hasDraft.current = dirty
  })
  React.useEffect(() => {
    const restart = () => {
      touched.current = false
      requestAnimationFrame(() => {
        if (box.current) start.current = draftOf(box.current)
      })
    }
    let clean = false
    const stops = [
      // hộp đang mở mà trang nhận dữ liệu mới: chưa sửa gì thì lấy mốc theo dữ liệu mới
      router.on("beforeUpdate", () => {
        clean = !hasDraft.current()
      }),
      router.on("success", () => {
        if (clean) restart()
        clean = false
      }),
      // vừa lưu từ chính hộp này mà hộp vẫn mở (quản lý nhãn, trạng thái): mốc mới. Lưu ở hộp con (thêm module) thì hộp này vẫn chưa lưu
      onSaved((sent) => {
        if (box.current && sentFrom(sent, box.current)) restart()
      }),
    ]
    return () => stops.forEach((stop) => stop())
  }, [])
  // nút Back của trình duyệt, F5: components/leave-guard.tsx hỏi hộp thoại có gì để mất không
  React.useEffect(() => {
    const answer = (e: Event) => {
      if (hasDraft.current()) e.preventDefault()
    }
    window.addEventListener("tm:has-draft", answer)
    return () => window.removeEventListener("tm:has-draft", answer)
  }, [])

  return (
    <DialogPortal data-slot="dialog-portal">
      <DialogOverlay style={own.overlay} />
      <DialogPrimitive.Content
        ref={mount}
        onCloseAutoFocus={returnFocusForKeyboard}
        data-slot="dialog-content"
        className={cn(CONTENT, className)}
        onPointerDownCapture={(e) => {
          touch()
          onPointerDownCapture?.(e)
        }}
        onKeyDownCapture={(e) => {
          touch()
          onKeyDownCapture?.(e)
        }}
        // dán, tự điền, đọc giọng nói: có chữ mà không qua phím hay chuột, giữ mốc lúc mở
        onInputCapture={(e) => {
          touched.current = true
          onInputCapture?.(e)
        }}
        onInteractOutside={(e) => {
          onInteractOutside?.(e)
          if (dirty()) e.preventDefault()
        }}
        onEscapeKeyDown={(e) => {
          onEscapeKeyDown?.(e)
          if (!e.defaultPrevented && dirty()) {
            e.preventDefault()
            setAsking(true)
          }
        }}
        {...props}
        style={{ ...own.content, ...style }}
      >
        <Depth.Provider value={depth + 1}>{children}</Depth.Provider>
        <DialogPrimitive.Close
          className="dialog-close"
          onClick={(e) => {
            if (dirty()) {
              e.preventDefault()
              setAsking(true)
            }
          }}
        >
          <XIcon />
          <span className="sr-only">{t("common.close")}</span>
        </DialogPrimitive.Close>
        <DialogPrimitive.Close ref={closer} hidden tabIndex={-1} />
        <Dialog open={asking} onOpenChange={setAsking}>
          <DialogPortal>
            <DialogOverlay style={inner.overlay} />
            <DialogPrimitive.Content
              style={inner.content}
              data-slot="dialog-content"
              data-test="discard-dialog"
              className={CONTENT}
            >
              <DialogTitle>{t("common.discard_title")}</DialogTitle>
              <DialogDescription>{t("common.discard_text")}</DialogDescription>
              <DialogFooter>
                <Button variant="neutral" onClick={() => setAsking(false)}>
                  {t("common.keep_editing")}
                </Button>
                <Button
                  variant="destructive"
                  data-test="discard"
                  onClick={() => {
                    setAsking(false)
                    closer.current?.click()
                  }}
                >
                  {t("common.discard")}
                </Button>
              </DialogFooter>
            </DialogPrimitive.Content>
          </DialogPortal>
        </Dialog>
      </DialogPrimitive.Content>
    </DialogPortal>
  )
}

function DialogHeader({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="dialog-header"
      className={cn("flex flex-col gap-2 text-center sm:text-left", className)}
      {...props}
    />
  )
}

function DialogFooter({ className, ...props }: React.ComponentProps<"div">) {
  return (
    <div
      data-slot="dialog-footer"
      className={cn(
        "flex flex-col-reverse gap-2 sm:flex-row sm:justify-end",
        className
      )}
      {...props}
    />
  )
}

function DialogTitle({
  className,
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Title>) {
  return (
    <DialogPrimitive.Title
      data-slot="dialog-title"
      className={cn("dialog-title", className)}
      {...props}
    />
  )
}

function DialogDescription({
  className,
  ...props
}: React.ComponentProps<typeof DialogPrimitive.Description>) {
  return (
    <DialogPrimitive.Description
      data-slot="dialog-description"
      className={cn("text-muted-foreground text-sm", className)}
      {...props}
    />
  )
}

export {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogOverlay,
  DialogPortal,
  DialogTitle,
  DialogTrigger,
}
