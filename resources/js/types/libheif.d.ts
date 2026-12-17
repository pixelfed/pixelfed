declare module 'libheif-js/libheif-wasm/libheif-bundle.mjs' {
  interface HeifImage {
    get_width(): number
    get_height(): number
    display(target: ImageData, done: (result: ImageData | null) => void): void
    free?(): void
  }

  interface HeifModule {
    HeifDecoder: new () => { decode(buffer: Uint8Array): HeifImage[] }
  }

  const factory: (options?: Record<string, unknown>) => HeifModule | Promise<HeifModule>
  export default factory
}
