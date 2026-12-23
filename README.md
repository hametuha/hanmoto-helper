# Hanmoto Helper

Contributors: hametuha, Takahashi_Fumiki  
Tags: publisher, isbn, book, inventory, woocommerce  
Requires at least: 6.6  
Tested up to: 7.2  
Requires PHP: 8.2  
Stable Tag: 1.0.0  
License: GPLv3 or later  
License URI: https://www.gnu.org/licenses/gpl-3.0.txt

日本の出版社向けに、書誌情報の表示と、在庫・書店取引の管理を行うWordPressプラグインです。

## Description

### 書誌情報

- ISBNから書誌情報を取得して表示する「ISBN」ブロック（[openBD](https://openbd.jp/) を利用）
- 書籍の一覧を表示するショートコード `[books limit="12"]`
- 出版社記号を登録して、自社の書誌情報を投稿として定期的に同期
- Amazonアソシエイト、楽天アフィリエイトのリンク

### WooCommerce連携

- 商品にISBN、著者、発行日などの書誌情報を登録
- 書店からの注文の受け付け

### 在庫と書店取引

WooCommerceを有効にし、設定で「注文管理」をオンにすると使えます。

- 入荷・納品・返品・イベント販売などの在庫変動の記録と、WooCommerceの在庫への反映
- 取引種別ごとの請求〆日の自動入力と、入金（実現日）の管理
- 納品書の作成
- 書店注文・返品の登録とCSVからの取り込み、FAX用の短冊の作成
- 在庫変動と在庫数のCSV出力（WP-CLI）

WooCommerceの注文は、在庫変動には自動で記録されません。

## Installation

1. [Releases](https://github.com/hametuha/hanmoto-helper/releases) から `hanmoto-helper.zip` をダウンロードします。
2. 管理画面の「プラグイン」→「プラグインを追加」からアップロードし、有効化します。
3. 「設定」→「版元機能設定」で、出版社記号などを入力します。
4. 在庫と書店取引の機能を使う場合は、同じ画面で「注文管理」を有効にします。
5. 「取引種別」の編集画面で、種別ごとに「請求〆日」を設定します。設定しない種別では、請求〆日は自動で入りません。

## WP-CLI

在庫変動の明細を出力します。期間は開始日と終了日を含みます。

```
wp hanmoto inventory-export --start=2026-04-01 --end=2027-03-31 > ~/ledger.csv
```

指定した日の終わり時点の、商品別の在庫数を出力します。

```
wp hanmoto stock-export --date=2027-03-31 > ~/stock.csv
```

どちらのコマンドも `--isbn-only` を付けると、ISBNが登録された商品だけを出力します。

出力には取引先名と金額が含まれます。公開ディレクトリには保存しないでください。ほかのコマンドは `wp help hanmoto` で確認できます。

<!-- only:github/ -->

## Development

PHP 8.2以上、Composer、Node.js（バージョンは `.node-version` を参照）が必要です。

```
composer install
npm ci
npm run package
```

| コマンド | 内容 |
|---|---|
| `composer lint` | PHPのコーディング規約 |
| `composer phpstan` | PHPの静的解析 |
| `composer test` | PHPUnit（WordPressのテスト環境が必要） |
| `npm run lint` | JavaScriptとSCSSのLint |
| `npm run package` | JavaScriptとCSSのビルド |

このリポジトリは公開されています。イシューやプルリクエストを書く前に、[CLAUDE.md](CLAUDE.md) の「公開リポジトリに書いてはいけないこと」を確認してください。

<!-- /only:github -->

## Changelog

変更履歴は [Releases](https://github.com/hametuha/hanmoto-helper/releases) を参照してください。
