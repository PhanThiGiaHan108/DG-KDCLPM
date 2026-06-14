<?php
use PHPUnit\Framework\TestCase;

// LỚP NGHIỆP VỤ ĐƯỢC ĐỒNG BỘ CHÍNH XÁC THEO BÁO CÁO ĐỒ ÁN
class LibraryService {
    public function getMemberLimits($rank) {
        if ($rank === 'VIP') {
            return ['max' => 15, 'days' => 30, 'label' => 'Thượng lưu'];
        }
        return ['max' => 5, 'days' => 14, 'label' => 'Tiêu chuẩn'];
    }
}

// LỚP KỊCH BẢN KIỂM THỬ TỰ ĐỘNG HỘP TRẮNG (ĐÃ NÂNG CẤP)
class LibraryTest extends TestCase {

    // Ca kiểm thử 1: Nhánh chuẩn VIP
    public function testGetMemberLimitsVIPBranch() {
        $service = new LibraryService();
        $result = $service->getMemberLimits('VIP');
        $this->assertEquals(15, $result['max']);
        $this->assertEquals(30, $result['days']);
        $this->assertEquals('Thượng lưu', $result['label']);
    }

    // Ca kiểm thử 2: Nhánh chuẩn hạng thông thường
    public function testGetMemberLimitsNormalBranch() {
        $service = new LibraryService();
        $result = $service->getMemberLimits('Normal');
        $this->assertEquals(5, $result['max']);
        $this->assertEquals(14, $result['days']);
        $this->assertEquals('Tiêu chuẩn', $result['label']);
    }

    // Ca kiểm thử 3 (BỔ SUNG): Nhánh độc giả lạ (Ví dụ: 'Guest') -> Hệ thống phải tự động đưa về hạng 'Tiêu chuẩn'
    public function testGetMemberLimitsWithUnknownRank() {
        $service = new LibraryService();
        $result = $service->getMemberLimits('Guest');
        $this->assertEquals(5, $result['max']); // Vẫn phải là 5 theo logic return mặc định
        $this->assertEquals('Tiêu chuẩn', $result['label']);
    }

    // Ca kiểm thử 4 (BỔ SUNG): Nhánh sai định dạng chữ hoa/thường ('vip') -> Hệ thống phân biệt nghiêm ngặt và đưa về 'Tiêu chuẩn'
    public function testGetMemberLimitsWithLowercaseVIP() {
        $service = new LibraryService();
        $result = $service->getMemberLimits('vip');
        $this->assertEquals(5, $result['max']);
        $this->assertEquals('Tiêu chuẩn', $result['label']);
    }
}