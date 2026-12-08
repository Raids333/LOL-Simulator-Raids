# Tài liệu Chuẩn hóa Thể thức & Dữ liệu Mùa giải LMHT 2026

## 1. Chuỗi giải đấu trong mùa giải

Mỗi mùa giải mô phỏng chạy theo đúng thứ tự:

1. **Lock-in 2026 (`LI`)**: 64 đội (60 đội chính + 4 đội khách mời `is_guest = 1`), Single Elimination (R64/R32/R16 Bo3, Tứ kết/Bán kết/Chung kết Bo5). Không cấp suất quốc tế và không tính Championship Points.
2. **Split 1 (`SPLIT1`)**: 6 khu vực thi đấu vòng bảng + Playoffs Double Elimination.
3. **First Stand (`FIRST_STAND`)**: 8 đội (`LCK1-2`, `LPL1-2`, `LEC1`, `LCS1`, `LCP1`, `CBLOL1`), 2 bảng GSL Bo3 → Knockout 4 đội Single Elimination Bo5.
4. **Split 2 (`SPLIT2`)**: 6 khu vực thi đấu vòng bảng + Playoffs Double Elimination.
5. **MSI 2026 (`MSI`)**: 8 đội (`LCK1-2`, `LPL1-2`, `LEC1`, `LCS1`, `LCP1`, `CBLOL1`), Double Elimination Bo5.
6. **Esports World Cup (`EWC`)**: 16 đội (Đương kim vô địch MSI + 15 suất theo thứ hạng Split 2 Playoffs: LCK 3, LPL 3, LCP 3, LEC 2, LCS 2, CBLOL 2), Single Elimination Bo3/Bo5.
7. **Split 3 (`SPLIT3`)**: 6 khu vực hoàn tất bảng điểm Championship Points và xác định các suất Worlds & DCGI.
8. **Worlds 2026 (`WORLDS`)** & **DCGI 2026 (`DCGI`)** *(chạy song song, độc lập)*:
   - **Worlds**: 19 đội (`LCK 4`, `LPL 4`, `LEC 3`, `LCS 3`, `LCP 3`, `CBLOL 2`). Play-In (4 đội chọn 1) → Swiss 16 đội (33 trận, 8 đội vào Knockout, 8 đội bị loại) → Knockout 8 đội Bo5.
   - **DCGI**: 12 đội không dự Worlds có tổng Championship Points cao nhất (`LPL 3`, `LCK 3`, `LCS 2`, `LEC 2`, `LCP 1`, `CBLOL 1`). Swiss 12 đội 4 vòng (vòng 1 Bo1 khác khu vực; vòng 2–4 Bo3; vòng 3 nhóm `0-2` đấu vòng tròn 3 đội Bo3 + tie-break hiệu số/Bo3 nếu cả 3 cùng `1-1`) → Knockout 8 đội Bo5.

## 2. Dữ liệu chuẩn (`database/sql/seed.sql` & `LolSimulatorSeeder`)

- **6 khu vực**: `LPL` (14 đội), `LCK` (10 đội), `LEC` (10 đội), `LCS` (8 đội), `LCP` (10 đội), `CBLOL` (8 đội) — tổng **60 đội chính** + **4 đội khách mời Lock-in** = **64 đội**.
- **9 giải đấu**: `LI`, `SPLIT1`, `FIRST_STAND`, `SPLIT2`, `MSI`, `EWC`, `SPLIT3`, `WORLDS`, `DCGI`.
- **Championship Points (`championship_point_rules`)**:
  - `LPL`, `LCK`, `LEC`, `LCS`, `CBLOL`: tính theo thứ hạng chung cuộc mỗi Split (`phase = FINAL`).
  - `LCP`: kết hợp điểm vòng bảng (`REGULAR`, hạng 1–8: `7..0`, hạng 9–10: `0`) + `game_wins * game_point_multiplier` (Split 1 ×1, Split 2 ×2, Split 3 ×3) + điểm Playoffs (`PLAYOFF`).

## 3. Công thức xác suất Elo (`MatchEngine`)

Xác suất đội A thắng 1 ván trước đội B:

$$P(A) = \frac{1}{1 + 10^{(R_B - R_A)/400}}$$

Mọi kết quả trong một mùa giải được kiểm soát hoàn toàn bởi `Random\Engine\Mt19937($seed)` nên cùng một `seed` luôn tái lập 100% kết quả giống nhau.
